<?php

declare(strict_types=1);

use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Mobile\PushKind;
use AdzerCMS\Mobile\Tests\Fixture\Courier;
use AdzerCMS\Mobile\Tests\Fixture\Studio;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    $container->services()->set(Studio::class)->autoconfigure()->public();

    $bundles = $builder->getParameter('kernel.bundles');
    if (\is_array($bundles) && [] === array_filter($bundles, static fn (string $bundle): bool => is_subclass_of($bundle, Module::class) && PushKind::Delivery === $bundle::kind())) {
        $container->services()->set(Courier::class)->autoconfigure()->public();
    }
};
