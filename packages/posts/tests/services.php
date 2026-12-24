<?php

declare(strict_types=1);

use AdzerCMS\Posts\Tests\Fixture\Board;
use AdzerCMS\Posts\Tests\Fixture\Diary;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Board::class)->autoconfigure()->public();
    $container->services()->set(Diary::class)->autoconfigure()->public();
};
