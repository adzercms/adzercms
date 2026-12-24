<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class BuilderProjectsBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    public static function formerMigrations(): array
    {
        return ['AdzerCMS\Builder\Migrations'];
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\BuilderProjects\\', '../src/')
            ->exclude(['../src/Entity/', '../src/BuilderProjectsBundle.php']);
    }
}
