<?php

declare(strict_types=1);

namespace AdzerCMS\DaData;

use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Organizations\DirectoryKind;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class DaDataBundle extends Module
{
    public static function kind(): Kind
    {
        return DirectoryKind::Directory;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\DaData\\', '../src/')
            ->exclude(['../src/DaDataBundle.php']);
    }
}
