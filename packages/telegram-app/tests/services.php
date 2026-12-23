<?php

declare(strict_types=1);

use AdzerCMS\TelegramApp\Tests\Fixture\Neighbour;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Neighbour::class)->autoconfigure()->public();
};
