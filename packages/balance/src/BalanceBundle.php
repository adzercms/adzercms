<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Realtime\LiveBalances;
use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Realtime\LiveEntities;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class BalanceBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Balance\\', '../src/')
            ->exclude(['../src/Entity/', '../src/Realtime/', '../src/BalanceBundle.php']);

        if (interface_exists(LiveEntities::class)) {
            $container->services()->set(LiveBalances::class)->autowire()->autoconfigure();
        }
    }
}
