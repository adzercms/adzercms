<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\PageCheck;
use AdzerCMS\Core\Tests\ModuleSuite;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Entries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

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

    /** @param list<string> $pages */
    #[Group('ACMS-CORE-1254')]
    #[Group('ACMS-CORE-1255')]
    #[DataProvider('currentBuilds')]
    public function testCurrentBuildOfSetIsAskedForHomeAndPageOfEachRoute(?string $build, array $pages, ?string $failing): void
    {
        $kernel = $this->instance();
        if (null !== $build) {
            $kernel->builds()->switchTo($build);
        }
        $command = new CommandTester((new Application($kernel))->find('adzercms:failing'));
        $asked = [];
        $dispatcher = self::dispatcher($kernel);
        $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use (&$asked): void {
            $asked = [...$asked, ...$event->isMainRequest() ? [$event->getRequest()->getUri()] : []];
        }, 1024);
        self::break($dispatcher);
        $file = $this->base.'/failing/1';

        self::assertSame(Command::SUCCESS, $command->execute(['file' => $file]));

        self::assertSame([$pages, $failing], [$asked, is_file($file) ? file_get_contents($file) : null]);
        $kernel->shutdown();
    }

    /** @return iterable<string, array{?string, list<string>, ?string}> */
    public static function currentBuilds(): iterable
    {
        yield 'set with a build' => ['b1', ['http://localhost/', 'http://localhost/guide', 'http://localhost/shelf/tales'], self::BROKEN];
        yield 'set without a build' => [null, [], null];
    }

    #[Group('ACMS-CORE-1274')]
    public function testPagesAreListedFromContentPreparedByRequestOfHome(): void
    {
        $prepared = false;
        $dispatcher = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        $dispatcher->addListener(KernelEvents::REQUEST, static function () use (&$prepared): void {
            $prepared = true;
        }, 1024);
        self::break($dispatcher);
        $pages = self::createStub(Pages::class);
        $pages->method('pages')->willReturnCallback(static function () use (&$prepared): array {
            return $prepared ? [new Page(self::BROKEN, new TranslatableMessage('fixture.shelf'), parameters: ['name' => 'tales'])] : [];
        });
        $urls = self::service(UrlGeneratorInterface::class);

        $check = new PageCheck(self::service(HttpKernelInterface::class, 'kernel'), new PageMap([$pages], $urls, self::service(Home::class)), self::service(Entries::class), self::service(Hosts::class), $urls);

        self::assertSame([self::BROKEN => 'http://localhost/shelf/tales'], $check->failing());
    }

    #[Group('ACMS-CORE-1254')]
    #[Group('ACMS-CORE-1255')]
    public function testSwitchIsRefusedOnPageFailingOnlyOnItsBuild(): void
    {
        $_SERVER[Builds::ENV] = 'b1';
        $kernel = $this->instance();
        $switch = new CommandTester((new Application($kernel))->find('adzercms:cache'));
        self::break(self::dispatcher($kernel));
        $failing = $this->base.'/failing/1';
        (new Filesystem())->dumpFile($failing, '');

        self::assertSame([Command::FAILURE, null], [$switch->execute(['--failing' => $failing]), $kernel->builds()->current()], 'the instance stays on its build');
        self::assertSame("page http://localhost/shelf/tales answers with a server error\n", $switch->getDisplay());

        (new Filesystem())->dumpFile($failing, self::BROKEN);
        self::assertSame([Command::SUCCESS, 'b1'], [$switch->execute(['--failing' => $failing]), $kernel->builds()->current()], 'a page which failed before the switch does not refuse it');

        self::assertSame(Command::SUCCESS, $switch->execute(['--failing' => $this->base.'/failing/2']), 'without the routes of the previous build no page is asked');
        $kernel->shutdown();
    }

    private function instance(): Kernel
    {
        $registry = Registry::installed();
        ModuleSuite::select($registry, array_filter([$registry->find('Theme')]));
        $_SERVER['APP_BUILD_DIR'] = $_SERVER['APP_CACHE_DIR'] = $this->base;
        $kernel = self::createKernel(['debug' => false]);
        self::assertInstanceOf(Kernel::class, $kernel);

        return $kernel;
    }

    private static function dispatcher(Kernel $kernel): EventDispatcherInterface
    {
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $dispatcher = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private static function break(EventDispatcherInterface $dispatcher): void
    {
        $dispatcher->addListener(KernelEvents::CONTROLLER, static function (ControllerEvent $event): void {
            self::BROKEN !== $event->getRequest()->attributes->get('_route') || throw new \RuntimeException('the page is broken');
        });
    }
}
