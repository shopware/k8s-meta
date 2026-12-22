<?php declare(strict_types=1);

namespace Shopware\K8sMeta\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\K8sMeta\Command\DrainDeadLetterCommand;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

class DrainDeadLetterCommandTest extends TestCase
{
    public function testMovesMessagesToFailureTransportAsRetryableFailures(): void
    {
        $deadLetter = new InMemoryTransport();
        $failed = new InMemoryTransport();
        $message = new \stdClass();
        $deadLetter->send(new Envelope($message));
        $deadLetter->send(new Envelope(new \stdClass()));

        $tester = $this->tester($deadLetter, $failed);

        static::assertSame(0, $tester->execute([]));
        static::assertSame([], $deadLetter->get());
        static::assertCount(2, $failed->getSent());

        $moved = $failed->getSent()[0];
        static::assertSame($message, $moved->getMessage());
        static::assertSame('async', $moved->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
    }

    public function testResetsDelayAndRetryCountForAFreshRetryCycle(): void
    {
        $clock = new MockClock();
        $deadLetter = new InMemoryTransport(null, $clock);
        $failed = new InMemoryTransport();
        $deadLetter->send(new Envelope(new \stdClass(), [new RedeliveryStamp(3), new DelayStamp(4000)]));
        $clock->sleep(5);

        $this->tester($deadLetter, $failed)->execute([]);

        $moved = $failed->getSent()[0];
        static::assertSame(0, RedeliveryStamp::getRetryCountFromEnvelope($moved));
        static::assertSame(0, $moved->last(DelayStamp::class)?->getDelay());
        static::assertCount(2, $moved->all(RedeliveryStamp::class));
    }

    public function testLimitStopsDraining(): void
    {
        $deadLetter = new InMemoryTransport();
        $failed = new InMemoryTransport();
        foreach (range(1, 3) as $ignored) {
            $deadLetter->send(new Envelope(new \stdClass()));
        }

        $this->tester($deadLetter, $failed)->execute(['--limit' => '2']);

        static::assertCount(2, $failed->getSent());
        static::assertCount(1, $deadLetter->get());
    }

    public function testZeroLimitDrainsEverything(): void
    {
        $deadLetter = new InMemoryTransport();
        $failed = new InMemoryTransport();
        foreach (range(1, 3) as $ignored) {
            $deadLetter->send(new Envelope(new \stdClass()));
        }

        static::assertSame(0, $this->tester($deadLetter, $failed)->execute(['--limit' => '0']));

        static::assertCount(3, $failed->getSent());
        static::assertSame([], $deadLetter->get());
    }

    #[DataProvider('invalidLimits')]
    public function testRejectsInvalidLimit(string $limit): void
    {
        $deadLetter = new InMemoryTransport();
        $failed = new InMemoryTransport();
        $deadLetter->send(new Envelope(new \stdClass()));

        $tester = $this->tester($deadLetter, $failed);

        static::assertSame(1, $tester->execute(['--limit' => $limit]));
        static::assertStringContainsString('The limit must be a non-negative integer', $tester->getDisplay());
        static::assertSame([], $failed->getSent());
        static::assertCount(1, $deadLetter->get());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'text' => ['typo'];
        yield 'empty' => [''];
        yield 'negative' => ['-5'];
        yield 'trailing text' => ['10abc'];
        yield 'decimal' => ['1.5'];
    }

    public function testFailsWithoutConfiguredTransports(): void
    {
        $tester = new CommandTester(new DrainDeadLetterCommand(null));

        static::assertSame(1, $tester->execute([]));
    }

    public function testRefusesSameTransportForBothSides(): void
    {
        $transport = new InMemoryTransport();

        static::assertSame(1, $this->tester($transport, $transport)->execute(['--failure' => 'dead_letter']));
    }

    private function tester(InMemoryTransport $deadLetter, InMemoryTransport $failed): CommandTester
    {
        $locator = new ServiceLocator([
            'dead_letter' => static fn () => $deadLetter,
            'failed' => static fn () => $failed,
        ]);

        return new CommandTester(new DrainDeadLetterCommand($locator));
    }
}
