<?php

declare(strict_types=1);

namespace AdzerCMS\MaxChannel;

use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Posts\PostKind;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class MaxChannelBundle extends Module
{
    public static function kind(): Kind
    {
        return PostKind::Channel;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\MaxChannel\\', '../src/')
            ->exclude(['../src/MaxChannelBundle.php']);
    }
}
