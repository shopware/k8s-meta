<?php declare(strict_types=1);

namespace Shopware\K8sMeta\DependencyInjection\Compiler;

use Shopware\K8sMeta\Messenger\RedisTransportFactory;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class RedisTransportFactoryPass implements CompilerPassInterface
{
    private const INNER_FACTORY_ID = 'messenger.transport.redis.factory';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::INNER_FACTORY_ID)) {
            return;
        }

        $factory = new Definition(RedisTransportFactory::class, [
            new Reference(RedisTransportFactory::class . '.inner'),
            '%env(MESSENGER_CONSUMER_NAME)%',
        ]);
        $factory->setDecoratedService(self::INNER_FACTORY_ID);
        $factory->addTag('messenger.transport_factory');

        $container->setDefinition(RedisTransportFactory::class, $factory);
    }
}
