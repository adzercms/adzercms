<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Opotopo\Catalog as OpotopoCatalog;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class ExtensionsBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Extensions\\', '../src/')
            ->exclude(['../src/Entity/', '../src/ExtensionsBundle.php', '../src/ExtensionsListings.php', '../src/CollectionPlacement.php']);

        if (interface_exists(OpotopoCatalog::class)) {
            $container->services()->set(ExtensionsListings::class)->autowire()->autoconfigure();
            $container->services()->set(CollectionPlacement::class)->autowire()->autoconfigure();
        }
    }
}
