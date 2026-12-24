<?php

declare(strict_types=1);

use AdzerCMS\Contracts\Ui\Pdf;
use AdzerCMS\Leads\Tests\Fixture\ItemSubject;
use AdzerCMS\Leads\Tests\Fixture\RecordedPdf;
use AdzerCMS\Payments\Tests\Fixture\Till;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(ItemSubject::class)->autoconfigure()->public();
    $container->services()->set(Till::class)->autoconfigure()->public();
    $container->services()->set(RecordedPdf::class)->decorate(Pdf::class, invalidBehavior: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)->args([service('.inner')])->public();
};
