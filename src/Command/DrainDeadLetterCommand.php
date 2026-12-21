<?php declare(strict_types=1);

namespace Shopware\K8sMeta\Command;

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

#[AsCommand(name: 'k8s:dead-letter:drain', description: 'Move messages from the dead letter transport to the failure transport')]
class DrainDeadLetterCommand extends Command
{
    public function __construct(private readonly ?ContainerInterface $transports)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dead-letter', null, InputOption::VALUE_REQUIRED, 'Name of the transport to drain', 'dead_letter')
            ->addOption('failure', null, InputOption::VALUE_REQUIRED, 'Name of the failure transport to move the messages to', 'failed')
            ->addOption('original', null, InputOption::VALUE_REQUIRED, 'Name of the transport the messages are retried on', 'async')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of messages to move, 0 for no limit', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $limit = filter_var($input->getOption('limit'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($limit === false) {
            $io->error(\sprintf('The limit must be a non-negative integer, "%s" given.', (string) $input->getOption('limit')));

            return self::FAILURE;
        }

        $deadLetterName = (string) $input->getOption('dead-letter');
        $failureName = (string) $input->getOption('failure');

        if ($deadLetterName === $failureName) {
            $io->error('The dead letter transport and the failure transport must be different.');

            return self::FAILURE;
        }

        $deadLetter = $this->transport($deadLetterName);
        $failure = $this->transport($failureName);

        if (!$deadLetter instanceof ReceiverInterface || !$failure instanceof SenderInterface) {
            $io->error(\sprintf('The transports "%s" and "%s" must be configured, and "%s" must be able to send.', $deadLetterName, $failureName, $failureName));

            return self::FAILURE;
        }

        $moved = 0;
        $undecodable = 0;

        while ($limit === 0 || $moved + $undecodable < $limit) {
            try {
                $envelopes = [...$deadLetter->get()];
            } catch (MessageDecodingFailedException $exception) {
                ++$undecodable;
                $io->warning($exception->getMessage());

                continue;
            }

            if ($envelopes === []) {
                break;
            }

            foreach ($envelopes as $envelope) {
                if ($limit !== 0 && $moved + $undecodable >= $limit) {
                    break;
                }

                $failure->send($this->asFailedMessage($envelope, (string) $input->getOption('original'), $deadLetterName));
                $deadLetter->ack($envelope);
                ++$moved;
            }
        }

        $io->success(\sprintf('Moved %d message(s) from "%s" to "%s".', $moved, $deadLetterName, $failureName));

        if ($undecodable > 0) {
            $io->warning(\sprintf('%d message(s) could not be decoded and were skipped (rejected by the transport).', $undecodable));
        }

        return self::SUCCESS;
    }

    private function transport(string $name): ?object
    {
        return $this->transports?->has($name) ? $this->transports->get($name) : null;
    }

    private function asFailedMessage(Envelope $envelope, string $originalTransport, string $deadLetterName): Envelope
    {
        return $envelope
            ->withoutAll(ReceivedStamp::class)
            ->withoutAll(TransportMessageIdStamp::class)
            ->withoutAll(SentToFailureTransportStamp::class)
            ->with(
                new SentToFailureTransportStamp($originalTransport),
                new ErrorDetailsStamp('DeadLetter', 0, \sprintf('Moved from the dead letter transport "%s".', $deadLetterName)),
                new DelayStamp(0),
                new RedeliveryStamp(0),
            );
    }
}
