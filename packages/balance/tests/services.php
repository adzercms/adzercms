<?php

declare(strict_types=1);

use AdzerCMS\Balance\Advances;
use AdzerCMS\Balance\Tests\Stand\Dollars;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Advances::class)->autowire()->public();
    $container->services()->set(Dollars::class)->autowire()->autoconfigure()->public();
};
