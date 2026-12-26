<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Build\KeptSelection;
use AdzerCMS\Core\Build\Preview;
use AdzerCMS\Core\Build\PreviewMark;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Installed;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Selection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\AssetMapper\Path\PublicAssetsPathResolverInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Process\PhpProcess;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Environment;

final class KernelTest extends KernelTestCase
{
    use Container;

    /** @var (\Closure(): void)|null */
    private ?\Closure $rejoin = null;

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null !== $this->rejoin) {
            ($this->rejoin)();
        }
    }

    /** @return array{string, string} */
    private function apart(): array
    {
        $own = bin2hex(random_bytes(4));
        $base = sys_get_temp_dir().'/adzercms-kernel-'.$own;
        [$server, $env, $cookies] = [$_SERVER, $_ENV, $_COOKIE];
        $this->rejoin = static function () use ($base, $server, $env, $cookies): void {
            [$_SERVER, $_ENV, $_COOKIE] = [$server, $env, $cookies];
            (new Filesystem())->remove($base);
        };

        return [$_SERVER['APP_BUILD_DIR'] = $base, $_SERVER['APP_CACHE_DIR'] = $base.'/runtime-'.$own];
    }

    /** @return array<string, int> */
    private static function files(string $directory): array
    {
        $files = [];
        foreach ((new Finder())->files()->ignoreDotFiles(false)->in($directory) as $file) {
            $files[$file->getPathname()] = $file->getInode();
        }
        ksort($files);

        return $files;
    }

    #[Group('ACMS-CORE-0018')]
    #[Group('ACMS-UI-0228')]
    #[DataProvider('moduleSets')]
    public function testCacheContainerAndStaticCarryModuleSet(?string $module, string $cache, string $container, string $static): void
    {
        $this->apart();
        $registry = Registry::installed();
        ModuleSuite::select($registry, array_filter([null === $module ? null : $registry->find($module)]));

        $kernel = self::bootKernel();
        $id = $kernel instanceof Kernel ? $kernel->modules()->id() : self::fail('the kernel of the development application is not the engine kernel');

        self::assertSame(\sprintf($cache, $id), basename($kernel->getBuildDir()));
        self::assertSame(\sprintf($container, $id), (new \ReflectionClass($kernel->getContainer()))->getShortName());
        self::assertSame('/assets/test/', self::assets(), 'debugging takes the files of the packages past the static of a build');

        self::ensureKernelShutdown();
        self::bootKernel(['debug' => false]);
        self::assertSame(\sprintf($static, $id), self::assets());
    }

    /** @return iterable<string, array{?string, string, string, string}> */
    public static function moduleSets(): iterable
    {
        yield 'without modules' => [null, 'test', 'App_KernelTestDebugContainer', '/assets/'];
        yield 'with modules' => ['Theme', 'test_%s', 'App_KernelTestDebugContainer_%s', '/assets/%s/'];
    }

    private static function assets(): string
    {
        return self::service(PublicAssetsPathResolverInterface::class, 'asset_mapper.public_assets_path_resolver')->resolvePublicPath('');
    }

    #[Group('ACMS-TEST-0168')]
    public function testAnalysisKeepsItsContainerApartFromConsolesBesideIt(): void
    {
        $this->apart();
        unset($_SERVER['APP_BUILD_DIR'], $_SERVER['APP_CACHE_DIR']);
        $consoles = self::createKernel()->getBuildDir();

        $analysis = require __DIR__.'/console-application.php';

        self::assertInstanceOf(Application::class, $analysis);
        self::assertNotSame($consoles, $analysis->getKernel()->getBuildDir());
    }

    #[Group('ACMS-CORE-1230')]
    public function testDataPoolOutlivesChangeOfModuleSet(): void
    {
        [$server, $env] = [$_SERVER, $_ENV];
        $registry = Registry::installed();
        $key = 'kept'.bin2hex(random_bytes(4));

        try {
            ModuleSuite::select($registry, []);
            self::bootKernel();
            $pool = self::service(CacheItemPoolInterface::class, 'cache.app');
            $pool->save($pool->getItem($key)->set(true));
            self::ensureKernelShutdown();

            ModuleSuite::select($registry, array_filter([$registry->find('Theme')]));
            self::bootKernel();
            $pool = self::service(CacheItemPoolInterface::class, 'cache.app');
            self::assertTrue($pool->getItem($key)->isHit(), 'an item of the data pool outlives the change of the module set');
            $pool->deleteItem($key);
        } finally {
            self::ensureKernelShutdown();
            [$_SERVER, $_ENV] = [$server, $env];
        }
    }

    #[Group('ACMS-CORE-0045')]
    public function testKernelWithoutDebugRunsOnBuildOfPointerAndCommandSwitchesInstance(): void
    {
        [$base, $runtime] = $this->apart();
        $builds = new Builds($base.'/test', $runtime.'/test');
        $builds->switchTo('b1');
        $running = self::bootKernel(['debug' => false]);
        self::assertSame([$base.'/test/b1', $runtime.'/test/b1'], [$running->getBuildDir(), $running->getCacheDir()]);

        $_SERVER[Builds::ENV] = 'b2';
        $refresh = new CommandTester((new Application(self::createKernel(['debug' => false])))->find('adzercms:cache'));
        $refresh->execute([]);

        self::assertSame(Command::SUCCESS, $refresh->getStatusCode());
        self::assertSame('b2', $builds->current());
        self::assertDirectoryExists($base.'/test/b1');

        self::ensureKernelShutdown();

        self::assertSame(['b1'], $builds->prune());
    }

    #[Group('ACMS-CORE-1223')]
    #[Group('ACMS-CORE-1224')]
    public function testRunningProcessLeavesBuildAloneAndKeepsNoPhpInRuntimeCache(): void
    {
        [$base, $runtime] = $this->apart();
        (new Builds($base.'/test', $runtime.'/test'))->switchTo('b1');
        self::bootKernel(['debug' => false]);
        self::ensureKernelShutdown();
        $built = self::files($base.'/test');

        self::bootKernel(['debug' => false]);
        $pool = self::service(CacheItemPoolInterface::class, 'cache.system');
        $pool->save($pool->getItem('rules')->set(['kept']));
        self::service(Environment::class, 'twig')->createTemplate('{{ 1 }}')->render();

        self::assertSame($built, self::files($base.'/test'), 'a process on the build writes nothing into the builds');
        self::assertSame(['kept'], $pool->getItem('rules')->get());
        $kept = self::files($runtime);
        self::assertNotSame([], $kept, 'the system pool lives in the runtime cache');
        self::assertSame([], array_filter(array_keys($kept), static fn (string $file): bool => str_contains((string) file_get_contents($file), '<?php')));
    }

    #[Group('ACMS-CORE-1184')]
    public function testPruneRemovesFreeBuildsOfEveryModuleSetKeepingTheirPointers(): void
    {
        [$base, $runtime] = $this->apart();
        $roots = [$base.'/test', $base.'/test_0123456789abcdef'];
        foreach ($roots as $root) {
            (new Filesystem())->mkdir([$root.'/b0', $root.'/b1']);
            (new Builds($root, $runtime.'/'.basename($root)))->switchTo('b1');
        }
        $prune = new CommandTester((new Application(self::createKernel(['debug' => false])))->find('adzercms:cache'));
        $prune->execute(['--prune' => true]);

        self::assertSame(Command::SUCCESS, $prune->getStatusCode());
        self::assertSame(
            [['b1'], ['b1']],
            array_map(static fn (string $root): array => array_values(preg_grep('/^b\d+$/', scandir($root) ?: []) ?: []), $roots),
            'the free build of each set goes, the build of its pointer stays',
        );
    }

    #[Group('ACMS-CORE-1175')]
    public function testDebugCacheWithoutBuildPointerIsDroppedOnChangeOfPackages(): void
    {
        [$base, $runtime] = $this->apart();
        $files = new Filesystem();
        $boot = static function (): string {
            $dir = self::bootKernel()->getBuildDir();
            self::ensureKernelShutdown();

            return $dir;
        };

        $dir = $boot();
        self::assertStringStartsWith($base.'/test', $dir);
        $files->dumpFile($dir.'/stale', '');
        $boot();
        self::assertFileExists($dir.'/stale', 'the cache of unchanged packages stays');

        $files->dumpFile($dir.'/.packages', 'other');
        $boot();
        self::assertFileDoesNotExist($dir.'/stale', 'a change of packages drops the cache');

        $files->dumpFile($dir.'/stale', '');
        $files->dumpFile($dir.'/.packages', 'other');
        (new Builds($dir, $runtime.'/'.basename($dir)))->switchTo('b1');
        $boot();
        self::assertFileExists($dir.'/stale', 'a cache under a build pointer stays');
    }

    #[Group('ACMS-CORE-1175')]
    public function testCacheDroppedByOneProcessIsKeptByAnotherThatWaitedForIt(): void
    {
        $this->apart();
        $files = new Filesystem();
        $dir = self::bootKernel()->getBuildDir();
        self::ensureKernelShutdown();
        $mark = (string) file_get_contents($dir.'/.packages');
        $files->dumpFile($dir.'/.packages', 'other');
        $lock = fopen($dir.'.lock', 'c');
        self::assertIsResource($lock);
        flock($lock, \LOCK_EX);

        $other = new PhpProcess(\sprintf(
            '<?php require %s; %s::environment("test"); echo "up"; (new App\Kernel("test", true))->getBuildDir();',
            var_export(ModuleSuite::root().'/vendor/autoload.php', true),
            ModuleSuite::class,
        ), ModuleSuite::root(), ['APP_BUILD_DIR' => $_SERVER['APP_BUILD_DIR']]);
        $other->start();
        $other->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'up'));
        usleep(300_000);
        self::assertTrue($other->isRunning(), 'the other process waits for the one that drops the cache');

        $files->dumpFile($dir.'/built', '');
        $files->dumpFile($dir.'/.packages', $mark);
        flock($lock, \LOCK_UN);

        self::assertSame(0, $other->wait(), $other->getErrorOutput());
        self::assertFileExists($dir.'/built');
    }

    #[Group('ACMS-CORE-0045')]
    #[Group('ACMS-CORE-0970')]
    #[Group('ACMS-CORE-1128')]
    #[DataProvider('liveSelections')]
    public function testKernelWithoutDebugTakesModulesOfSwitchedBuildNotOfDotenvEdit(string $dotenv, string $cached): void
    {
        [$base] = $this->apart();
        $_SERVER[Builds::ENV] = 'b1';
        $refresh = new CommandTester((new Application(self::createKernel(['debug' => false])))->find('adzercms:cache'));
        self::assertSame(Command::SUCCESS, $refresh->execute([]));
        unset($_SERVER[Builds::ENV]);
        $_SERVER['THEME_MODULE'] = $_ENV['THEME_MODULE'] = 'Threadbare';
        $_SERVER['SYMFONY_DOTENV_VARS'] = $dotenv;
        $set = Selection::of(Registry::installed(), static fn (string $name): string => 'THEME_MODULE' === $name ? 'Threadbare' : '')->id();

        self::assertSame($base.'/'.\sprintf($cached, $set), self::bootKernel(['debug' => false])->getBuildDir());
    }

    /** @return iterable<string, array{string, string}> */
    public static function liveSelections(): iterable
    {
        yield 'edited .env stays out of the running instance' => ['THEME_MODULE', 'test/b1'];
        yield 'environment of the process selects for the process' => ['', 'test_%s'];
    }

    #[Group('ACMS-CORE-0970')]
    public function testKernelWithoutDebugKeepsModuleSetOfSwitchedBuildAfterEditOfModuleManifest(): void
    {
        [$base] = $this->apart();
        $values = ['ANALYTICS_MODULES' => 'GoogleAnalytics,YandexMetrika'];
        $manifests = Registry::manifests();
        $edited = Selection::of(Registry::of($manifests), static fn (string $name): string => $values[$name] ?? '')->id();
        $kept = new KeptSelection($values, array_replace_recursive($manifests, ['adzercms/google-analytics' => ['require' => ['adzercms/yandex-metrika' => '*']]]));
        $kept->write($base.'/test.selection');
        $_SERVER['SYMFONY_DOTENV_VARS'] = implode(',', array_keys($values));

        self::assertNotSame($edited, $kept->selection()->id());
        self::assertSame($base.'/test_'.$kept->selection()->id(), self::createKernel(['debug' => false])->getBuildDir());
    }

    #[Group('ACMS-CORE-0970')]
    #[Group('ACMS-CORE-1000')]
    #[Group('ACMS-CORE-1001')]
    #[Group('ACMS-CORE-1002')]
    #[DataProvider('previewMarks')]
    public function testPreviewBuildServesRequestOfValidMarkUntilOrdinarySwitch(?int $term, string $theme, bool $previewed): void
    {
        [$base] = $this->apart();
        $built = static fn (): string => self::bootKernel(['debug' => false])->getBuildDir();
        $switch = static function (string $build, bool $preview): void {
            $_SERVER[Builds::ENV] = $build;
            self::assertSame(Command::SUCCESS, (new CommandTester((new Application(self::createKernel(['debug' => false])))->find('adzercms:cache')))->execute($preview ? ['--preview' => true] : []));
            unset($_SERVER[Builds::ENV]);
        };

        $switch('b1', false);
        $_SERVER['THEME_MODULE'] = $_ENV['THEME_MODULE'] = 'Threadbare';
        $switch('b2', true);
        unset($_SERVER['THEME_MODULE'], $_ENV['THEME_MODULE']);
        $set = Selection::of(Registry::installed(), static fn (string $name): string => 'THEME_MODULE' === $name ? 'Threadbare' : '')->id();
        if (null !== $term) {
            $_COOKIE[Preview::COOKIE] = Preview::mark($theme, time() + $term, Selection::environment('APP_SECRET'));
        }

        self::assertSame($previewed ? $base.'/test_'.$set.'/b2' : $base.'/test/b1', $built());
        self::assertSame(
            $previewed ? ['template' => '@Core/preview/bar.html.twig', 'context' => ['theme' => 'Threadbare']] : null,
            self::service(PreviewMark::class)->fragment(null),
            'the page of the preview carries the bar of its theme',
        );
        self::ensureKernelShutdown();

        $switch('b3', false);

        self::assertSame($base.'/test/b3', $built(), 'an ordinary switch drops the preview');
    }

    /** @return iterable<string, array{?int, string, bool}> */
    public static function previewMarks(): iterable
    {
        yield 'valid mark' => [Preview::TERM, 'Threadbare', true];
        yield 'without mark' => [null, 'Threadbare', false];
        yield 'expired mark' => [-1, 'Threadbare', false];
        yield 'mark of another theme' => [Preview::TERM, 'Theme', false];
    }

    #[Group('ACMS-CORE-0011')]
    #[Group('ACMS-CORE-0012')]
    public function testUnselectedModuleLeavesNoTraceInInstance(): void
    {
        $kernel = self::bootKernel();
        $selected = $kernel instanceof Kernel
            ? array_map(static fn (Installed $module): string => $module->key, $kernel->modules()->modules)
            : self::fail('the kernel of the development application is not the engine kernel');
        $registry = Registry::installed();
        $foreign = [];
        foreach ($registry->kinds() as $kind) {
            foreach ($registry->ofKind($kind) as $module) {
                if (!\in_array($module->key, $selected, true)) {
                    $foreign[] = (new \ReflectionClass($module->bundle))->getNamespaceName().'\\';
                }
            }
        }
        self::assertNotSame([], $foreign, 'the development application installs modules outside the selection');

        $of = static fn (mixed $name): bool => \is_string($name) && [] !== array_filter($foreign, static fn (string $namespace): bool => str_starts_with($name, $namespace));
        $traces = array_map(static fn (string $id): string => 'service '.$id, array_filter(self::getContainer()->getServiceIds(), $of));
        foreach ((new Application($kernel))->all() as $name => $command) {
            if ($of(($command instanceof LazyCommand ? $command->getCommand() : $command)::class)) {
                $traces[] = 'command '.$name;
            }
        }
        foreach (self::service(RouterInterface::class, 'router')->getRouteCollection() as $name => $route) {
            if ($of($route->getDefault('_controller'))) {
                $traces[] = 'route '.$name;
            }
        }
        foreach (self::service(EntityManagerInterface::class)->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($of($metadata->getName())) {
                $traces[] = 'entity '.$metadata->getName();
            }
        }

        self::assertSame([], array_values($traces), 'an unselected module is built into the instance');
    }

    #[Group('ACMS-CORE-0003')]
    public function testUnknownModuleOfInstanceStopsKernelBoot(): void
    {
        $_SERVER['MODULES'] = $_ENV['MODULES'] = 'Nope';

        try {
            self::bootKernel();
            self::fail('kernel booted with an unknown module');
        } catch (\LogicException $refusal) {
            self::assertStringStartsWith('module "Nope" in MODULES is not installed, available:', $refusal->getMessage());
        } finally {
            unset($_SERVER['MODULES'], $_ENV['MODULES']);
        }
    }

    #[Group('ACMS-TEST-0128')]
    #[Group('ACMS-UI-0150')]
    public function testImportmapClientGoesPastAnswersOfTestsAndRetriesTransportFailure(): void
    {
        $asked = [];
        self::service(HttpAnswers::class)->respond(static function (string $method, string $url) use (&$asked): MockResponse {
            $asked[] = $url;

            return new MockResponse();
        });

        $response = self::service(HttpClientInterface::class, 'asset_mapper.http_client')->request('GET', 'http://127.0.0.1:1/', ['max_retries' => 1]);
        try {
            $response->getStatusCode();
            self::fail('a closed port answered the importmap client');
        } catch (TransportExceptionInterface) {
        }

        self::assertSame([], $asked, 'the importmap client asked the answers of tests');
        self::assertSame(1, $response->getInfo('retry_count'), 'the importmap client retries a transport failure');
    }
}
