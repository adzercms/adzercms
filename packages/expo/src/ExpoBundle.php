<?php

declare(strict_types=1);

namespace AdzerCMS\Expo;

use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Mobile\PushKind;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class ExpoBundle extends Module
{
    public static function kind(): Kind
    {
        return PushKind::Delivery;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Expo\\', '../src/')
            ->exclude(['../src/ExpoBundle.php']);
    }
}
