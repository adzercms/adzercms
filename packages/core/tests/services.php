<?php

declare(strict_types=1);

use AdzerCMS\Core\Tests\ErrorDigest;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\RowLocks;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // ACMS-TEST-0206
    $container->services()->set('error_handler.error_renderer.html', ErrorDigest::class);
    $container->services()->set(HttpAnswers::class)->public();
    $container->services()->set(RowLocks::class)->autoconfigure();
};
