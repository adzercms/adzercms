<?php

declare(strict_types=1);

use AdzerCMS\Referrals\Tests\Fixture\Gifts;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Gifts::class)->autoconfigure()->public();
};
