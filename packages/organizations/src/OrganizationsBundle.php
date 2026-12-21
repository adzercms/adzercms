<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Organizations\Site\ContactsBlock;
use AdzerCMS\Pages\Block;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class OrganizationsBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    public static function kinds(): array
    {
        return [DirectoryKind::Directory];
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Organizations\\', '../src/')
            ->exclude(['../src/Entity/', '../src/Site/', '../src/OrganizationsBundle.php']);

        if (interface_exists(Block::class)) {
            $container->services()->set(ContactsBlock::class)->autowire()->autoconfigure();
        }
    }
}
