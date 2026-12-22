<?php

declare(strict_types=1);

use AdzerCMS\Admin\Tests\Fixture\LocalBase;
use AdzerCMS\Cabinet\Tests\Fixture\Pager;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Tests\Account\Fixture\OpenPolicy;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\Login\Fixture\CatchListener;
use AdzerCMS\Core\Tests\Notice\Fixture\EchoListener;
use AdzerCMS\Core\Tests\Notice\Fixture\Flare\FlareChannel;
use AdzerCMS\Core\Tests\Notice\Fixture\NoticeController;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelaySettings;
use AdzerCMS\Core\Tests\Schedule\Fixture\Dormant;
use AdzerCMS\Core\Tests\Schedule\Fixture\Fault;
use AdzerCMS\Core\Tests\Schedule\Fixture\Killed;
use AdzerCMS\Core\Tests\Schedule\Fixture\Tick;
use AdzerCMS\Core\Tests\Security\Fixture\AccountController;
use AdzerCMS\Core\Tests\Security\Fixture\AccountNumbers;
use AdzerCMS\Core\Tests\Seo\Fixture\GuideController;
use AdzerCMS\Core\Tests\Seo\Fixture\GuidePages;
use AdzerCMS\Core\Tests\Setting\Fixture\Shop;
use AdzerCMS\Core\Tests\Translation\Fixture\LocaleController;
use AdzerCMS\Core\Tests\Translation\Fixture\PlacesController;
use AdzerCMS\Core\Tests\Ui\Fixture\Desk;
use AdzerCMS\Core\Tests\Ui\Fixture\FrameController;
use AdzerCMS\Core\Tests\Ui\Fixture\Ledger;
use AdzerCMS\Core\Tests\Ui\Fixture\ListController;
use AdzerCMS\Core\Tests\Ui\Fixture\Masthead;
use PhpTuf\ComposerStager\API\Process\Service\ComposerProcessRunnerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $services->set(HttpAnswers::class)->public();
    $services->set(OpenPolicy::class)->autoconfigure()->public();
    $services->set(Ledger::class)->autoconfigure()->public();
    $services->set(Masthead::class)->autoconfigure();
    $services->set(Pager::class)->autoconfigure();
    $services->set(Desk::class)->autoconfigure()->public();
    $services->set(EchoListener::class)->autoconfigure();
    $services->set(CatchListener::class)->autoconfigure();
    $services->set(FlareChannel::class)->autoconfigure()->autowire()->public();
    $services->set(Shop::class)->autoconfigure();
    $services->set(RelaySettings::class)->autoconfigure();
    $services->set(AccountNumbers::class)->autoconfigure();
    $services->set(AccountController::class)->autoconfigure()->autowire();
    $services->set(NoticeController::class)->autoconfigure()->autowire();
    $services->set(LocaleController::class)->autoconfigure()->autowire();
    $services->set(PlacesController::class)->autoconfigure()->autowire();
    $services->set(FrameController::class)->autoconfigure()->autowire();
    $services->set(ListController::class)->autoconfigure()->autowire();
    $services->set(GuidePages::class)->autoconfigure();
    $services->set(GuideController::class)->autoconfigure()->autowire();
    $services->set(Tick::class)->autoconfigure();
    $services->set(Dormant::class)->autoconfigure();
    $services->set(Fault::class)->autoconfigure();
    $services->set(Killed::class)->autoconfigure();
    $services->set(LocalBase::class)->decorate(ComposerProcessRunnerInterface::class)->args([service('.inner')]);
    $services->set('logger', NullLogger::class);
    $services->alias('test.'.Photos::class, Photos::class)->public();
};
