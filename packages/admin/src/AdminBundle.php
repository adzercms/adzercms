<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Realtime\LiveEntities;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class AdminBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Admin;
    }

    public function build(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(TranslationScope::class)->addTag(TranslationScope::class);
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array<string, class-string> $bundles */
        $bundles = $builder->getParameter('kernel.bundles');
        $described = AssembledModules::describe($bundles);
        foreach (array_filter(array_column($described, 'package')) as $package) {
            $builder->fileExists(Registry::path($package).'/composer.json');
        }
        $builder->setParameter(AssembledModules::DESCRIBED, $builder->getParameterBag()->escapeValue($described));

        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Admin\\', '../src/')
            ->exclude(['../src/Entity/', '../src/AdminBundle.php', '../src/LiveModules.php']);

        if (interface_exists(LiveEntities::class)) {
            $container->services()->set(LiveModules::class)->autowire()->autoconfigure();
        }
    }
}
