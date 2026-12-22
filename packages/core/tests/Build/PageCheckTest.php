<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Tests\ModuleSuite;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class PageCheckTest extends SchemaTestCase
{
    private const BROKEN = 'fixture_shelf';

    private string $base;
    /** @var array{array<mixed>, array<mixed>} */
    private array $environment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/adzercms-pages-'.bin2hex(random_bytes(4));
        $this->environment = [$_SERVER, $_ENV];
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_ENV] = $this->environment;
        (new Filesystem())->remove($this->base);
        parent::tearDown();
    }

    #[Group('ACMS-CORE-1254')]
    #[Group('ACMS-CORE-1255')]
    public function testHomeAndPageOfEachRouteAreAskedAndFailingRoutesWritten(): void
    {
        $asked = [];
        $dispatcher = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use (&$asked): void {
            $asked = [...$asked, ...$event->isMainRequest() ? [$event->getRequest()->getUri()] : []];
        }, 1024);
        self::break($dispatcher);

        self::assertSame(Command::SUCCESS, self::command('adzercms:failing')->execute(['file' => $this->base.'/failing/1']));

        self::assertSame(['http://localhost/', 'http://localhost/guide', 'http://localhost/shelf/tales'], $asked);
        self::assertSame(self::BROKEN, file_get_contents($this->base.'/failing/1'));
    }

    #[Group('ACMS-CORE-1254')]
    #[Group('ACMS-CORE-1255')]
    public function testSwitchIsRefusedOnPageFailingOnlyOnItsBuild(): void
    {
        $registry = Registry::installed();
        ModuleSuite::select($registry, array_filter([$registry->find('Theme')]));
        $_SERVER['APP_BUILD_DIR'] = $_SERVER['APP_CACHE_DIR'] = $this->base;
        $_SERVER[Builds::ENV] = 'b1';
        $kernel = self::createKernel(['debug' => false]);
        self::assertInstanceOf(Kernel::class, $kernel);
        $switch = new CommandTester((new Application($kernel))->find('adzercms:cache'));
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        self::break($dispatcher);
        $failing = $this->base.'/failing/1';
        (new Filesystem())->dumpFile($failing, '');

        self::assertSame([Command::FAILURE, null], [$switch->execute(['--failing' => $failing]), $kernel->builds()->current()], 'the instance stays on its build');
        self::assertSame("page http://localhost/shelf/tales answers with a server error\n", $switch->getDisplay());

        (new Filesystem())->dumpFile($failing, self::BROKEN);
        self::assertSame([Command::SUCCESS, 'b1'], [$switch->execute(['--failing' => $failing]), $kernel->builds()->current()], 'a page which failed before the switch does not refuse it');

        self::assertSame(Command::SUCCESS, $switch->execute(['--failing' => $this->base.'/failing/2']), 'without the routes of the previous build no page is asked');
        $kernel->shutdown();
    }

    private static function break(EventDispatcherInterface $dispatcher): void
    {
        $dispatcher->addListener(KernelEvents::CONTROLLER, static function (ControllerEvent $event): void {
            self::BROKEN !== $event->getRequest()->attributes->get('_route') || throw new \RuntimeException('the page is broken');
        });
    }
}
