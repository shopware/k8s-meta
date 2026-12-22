<?php declare(strict_types=1);

namespace Shopware\K8sMeta\Tests\Messenger;

use PHPUnit\Framework\TestCase;
use Shopware\K8sMeta\Messenger\RedisTransportFactory;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

class RedisTransportFactoryTest extends TestCase
{
    public function testAddsTheConsumerNameOfThePod(): void
    {
        $inner = new RecordingFactory();

        (new RedisTransportFactory($inner, 'worker-abc'))->createTransport('redis://h/stream', ['group' => 'g'], $this->createStub(SerializerInterface::class));

        static::assertSame(['group' => 'g', 'consumer' => 'worker-abc'], $inner->options);
        static::assertSame('redis://h/stream', $inner->dsn);
    }

    public function testTransportOptionKeepsItsOwnConsumer(): void
    {
        $inner = new RecordingFactory();

        (new RedisTransportFactory($inner, 'worker-abc'))->createTransport('redis://h/stream', ['consumer' => 'own'], $this->createStub(SerializerInterface::class));

        static::assertSame(['consumer' => 'own'], $inner->options);
    }

    public function testSupportsDelegatesToInnerFactory(): void
    {
        static::assertTrue((new RedisTransportFactory(new RecordingFactory(), 'worker-abc'))->supports('redis://h/stream', []));
    }
}
