<?php declare(strict_types=1);

namespace Shopware\K8sMeta\Tests;

use PHPUnit\Framework\TestCase;
use Shopware\K8sMeta\Messenger\RedisTransportFactory;
use Shopware\K8sMeta\Tests\Fixtures\TestKernel;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class MessengerIntegrationTest extends TestCase
{
    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $kernel = new TestKernel('dev', true);
        (new \ReflectionMethod($kernel, 'initializeBundles'))->invoke($kernel);

        $container = (new \ReflectionMethod($kernel, 'buildContainer'))->invoke($kernel);
        \assert($container instanceof ContainerBuilder);
        $container->compile();

        $this->container = $container;
    }

    public function testAsyncTransportHasNoRedisOnlyOptions(): void
    {
        $options = $this->container->getDefinition('messenger.transport.async')->getArgument(1);

        static::assertArrayNotHasKey('consumer', $options, 'a Doctrine or SQS DSN rejects the Redis option "consumer"');
    }

    public function testRedisTransportsGetTheConsumerNameOfThePod(): void
    {
        static::assertContains(RedisTransportFactory::class, $this->transportFactoryClasses());
    }

    /**
     * @return list<string>
     */
    private function transportFactoryClasses(): array
    {
        $factories = $this->container->getDefinition('messenger.transport_factory')->getArgument(0);
        \assert($factories instanceof IteratorArgument);

        return array_map(
            fn (Definition|Reference $factory): string => (string) ($factory instanceof Reference ? $this->container->findDefinition((string) $factory) : $factory)->getClass(),
            array_values($factories->getValues()),
        );
    }
}
