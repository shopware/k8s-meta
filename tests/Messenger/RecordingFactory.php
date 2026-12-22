<?php declare(strict_types=1);

namespace Shopware\K8sMeta\Tests\Messenger;

use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

class RecordingFactory implements TransportFactoryInterface
{
    public string $dsn = '';

    /**
     * @var array<string, mixed>
     */
    public array $options = [];

    public function createTransport(string $dsn, array $options, SerializerInterface $serializer): TransportInterface
    {
        $this->dsn = $dsn;
        $this->options = $options;

        return new InMemoryTransport();
    }

    public function supports(string $dsn, array $options): bool
    {
        return true;
    }
}
