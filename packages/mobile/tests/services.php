<?php

declare(strict_types=1);

use AdzerCMS\Mobile\Tests\Fixture\Studio;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Studio::class)->autoconfigure()->public();
};
