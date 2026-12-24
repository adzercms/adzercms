<?php

declare(strict_types=1);

namespace AdzerCMS\Core;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Build\HeldBuild;
use AdzerCMS\Core\Build\Preview;
use AdzerCMS\Core\Module\Installed;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Selection;
use AdzerCMS\Core\Site\Hosts;
use Composer\Autoload\ClassLoader;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\RouteCollection;

use function Symfony\Component\Clock\now;

abstract class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        getBuildDir as private configuredBuildDir;
        getCacheDir as private configuredCacheDir;
        registerBundles as private configuredBundles;
        configureContainer as private configuredContainer;
        configureRoutes as private configuredRoutes;
        loadRoutes as private configuredLoadRoutes;
    }

    public const ASSETS = 'adzercms.assets';
    public const SURFACE = 'ADZERCMS_SURFACE';

    private const TEST = 'test';
    private const TEST_SERVICES = '/tests/services.php';
    private const ASSETS_ROOT = '/assets/';
    private const PUBLIC = '/public';
    private const BUILDS = '/var/build/';
    private const BUILDS_ENV = 'APP_BUILD_DIR';
    private const SELECTION = '.selection';
    private const PREVIEW = '.preview';
    private const SECRET = 'APP_SECRET';
    private const DOTENV = 'SYMFONY_DOTENV_VARS';
    private const PACKAGES = '/composer/installed.json';
    private const PACKAGES_MARK = '/.packages';
    private const LOCK = '.lock';

    private static ?string $packages = null;

    private ?Selection $modules = null;
    private ?HeldBuild $held = null;
    private ?string $buildDir = null;
    private ?string $previewed = null;

    public function registerBundles(): iterable
    {
        yield from $this->configuredBundles();

        foreach ($this->modules()->modules as $module) {
            yield new ($module->bundle)();
        }
    }

    public function getBuildDir(): string
    {
        if (null === $this->buildDir) {
            $this->held = $this->debug ? null : $this->builds()->hold(Builds::fixed());
            $this->buildDir = $this->directory($this->buildsBase());

            if ($this->debug && null === $this->builds()->current()) {
                self::dropStale($this->buildDir);
            }
        }

        return $this->buildDir;
    }

    public function getCacheDir(): string
    {
        $build = $this->getBuildDir();

        return $this->debug ? $build : $this->directory($this->configuredCacheDir());
    }

    private function directory(string $base): string
    {
        return Builds::root($base, $this->modules()->id()).(null === $this->held?->name ? '' : '/'.$this->held->name);
    }

    private function buildsBase(): string
    {
        return isset($_SERVER[self::BUILDS_ENV]) ? $this->configuredBuildDir() : $this->getProjectDir().self::BUILDS.$this->environment;
    }

    private static function dropStale(string $dir): void
    {
        $vendor = array_key_first(ClassLoader::getRegisteredLoaders());
        $packages = self::$packages ??= null !== $vendor && is_file($vendor.self::PACKAGES) ? (string) hash_file('xxh128', $vendor.self::PACKAGES) : '';
        $mark = $dir.self::PACKAGES_MARK;
        $fresh = static fn (): bool => @file_get_contents($mark) === $packages;
        if ($fresh()) {
            return;
        }

        $files = new Filesystem();
        $files->mkdir(\dirname($dir));
        $lock = fopen($dir.self::LOCK, 'c');
        if (false === $lock || !flock($lock, \LOCK_EX)) {
            throw new \RuntimeException(\sprintf('lock of the cache %s is not taken', $dir));
        }

        try {
            if (!$fresh()) {
                $files->remove($dir);
                $files->dumpFile($mark, $packages);
            }
        } finally {
            fclose($lock);
        }
    }

    public function cacheBuild(): ?string
    {
        $this->getBuildDir();

        return $this->held?->name;
    }

    public function builds(): Builds
    {
        return $this->buildsOf($this->modules()->id());
    }

    /** @return list<Builds> */
    public function currentBuilds(): array
    {
        return array_map($this->buildsOf(...), $this->currentSets());
    }

    /** @return list<Builds> */
    public function otherBuilds(): array
    {
        return array_map($this->buildsOf(...), array_values(array_diff(Builds::sets($this->buildsBase()), $this->currentSets())));
    }

    private function buildsOf(string $set): Builds
    {
        return new Builds(Builds::root($this->buildsBase(), $set), Builds::root($this->configuredCacheDir(), $set));
    }

    /** @return list<string> */
    public function strayAssets(): array
    {
        return Builds::strays($this->buildsBase(), $this->getProjectDir().self::PUBLIC.rtrim(self::ASSETS_ROOT, '/'));
    }

    public function preview(): Preview
    {
        return new Preview($this->buildsBase().self::PREVIEW);
    }

    public function previewed(): ?string
    {
        $this->modules();

        return $this->previewed;
    }

    public function shutdown(): void
    {
        parent::shutdown();
        $this->held?->release();
        $this->held = null;
        $this->buildDir = null;
    }

    public function modules(): Selection
    {
        return $this->modules ??= Selection::of(Registry::installed(), $this->selection());
    }

    public function keepSelection(): void
    {
        (new Filesystem())->dumpFile($this->selectionFile(), json_encode($this->selected(), \JSON_THROW_ON_ERROR));
    }

    public function keepPreview(): void
    {
        $theme = array_find($this->modules()->modules, static fn (Installed $module): bool => CoreKind::Theme === $module->kind)
            ?? throw new \LogicException('a preview takes a selected theme');

        $this->preview()->keep($theme->key, $this->selected());
    }

    /** @return array<string, string> */
    private function selected(): array
    {
        $values = [];
        foreach (Registry::installed()->kinds() as $kind) {
            $values[$kind->environment()] = Selection::environment($kind->environment());
        }

        return $values;
    }

    /** @return \Closure(string): string */
    private function selection(): \Closure
    {
        $file = $this->selectionFile();

        if ($this->debug || null !== Builds::fixed()) {
            return Selection::environment(...);
        }

        $values = $this->previewing() ?? (is_file($file) ? json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR) : null);
        $dotenv = explode(',', (string) ($_SERVER[self::DOTENV] ?? $_ENV[self::DOTENV] ?? ''));

        return null === $values
            ? Selection::environment(...)
            : static fn (string $name): string => match (true) {
                !\in_array($name, $dotenv, true) && null !== ($_SERVER[$name] ?? $_ENV[$name] ?? null) => Selection::environment($name),
                \is_array($values) && \is_string($values[$name] ?? null) => $values[$name],
                default => '',
            };
    }

    /** @return array<string, string>|null */
    private function previewing(): ?array
    {
        $mark = $_COOKIE[Preview::COOKIE] ?? null;
        $theme = \is_string($mark) ? Preview::marked($mark, now()->getTimestamp(), Selection::environment(self::SECRET)) : null;
        $kept = null === $theme ? null : $this->preview()->read();
        if (null === $kept || $theme !== $kept['theme']) {
            return null;
        }
        $this->previewed = $theme;

        return $kept['values'];
    }

    /** @return list<string> */
    private function currentSets(): array
    {
        $kept = $this->preview()->read();
        try {
            $preview = null === $kept ? null : Selection::of(Registry::installed(), static fn (string $name): string => $kept['values'][$name] ?? '')->id();
        } catch (\LogicException) {
            $preview = null;
        }

        return [$this->modules()->id(), ...null === $preview ? [] : [$preview]];
    }

    private function selectionFile(): string
    {
        return $this->buildsBase().self::SELECTION;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $this->configuredContainer($container);

        if (self::TEST !== $this->environment) {
            return;
        }

        $prefixes = array_merge(...array_map(static fn (ClassLoader $loader): array => $loader->getPrefixesPsr4(), array_values(ClassLoader::getRegisteredLoaders())));
        foreach (isset($_SERVER[self::SURFACE]) ? [$this->getBundle('CoreBundle')] : $this->getBundles() as $bundle) {
            if (CoreBundle::engine($bundle::class) && isset($prefixes[$bundle->getNamespace().'\\Tests\\']) && is_file($bundle->getPath().self::TEST_SERVICES)) {
                $container->import($bundle->getPath().self::TEST_SERVICES);
            }
        }
    }

    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $routes = $this->configuredLoadRoutes($loader);
        Hosts::bind($routes);

        return $routes;
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $this->configuredRoutes($routes);
        $routes->import('security.route_loader.logout', 'service');

        foreach ($this->getBundles() as $bundle) {
            if (CoreBundle::engine($bundle::class) && is_dir($bundle->getPath().'/src/Controller')) {
                $routes->import($bundle->getPath().'/src/Controller', 'attribute');
            }
        }
    }

    protected function getContainerClass(): string
    {
        return parent::getContainerClass().$this->mark('_');
    }

    /** @return array<string, array<mixed>|bool|string|int|float|\UnitEnum|null> */
    protected function getKernelParameters(): array
    {
        return parent::getKernelParameters() + [self::ASSETS => self::ASSETS_ROOT.($this->debug ? $this->environment.'/' : $this->mark('', '/'))];
    }

    private function mark(string $before, string $after = ''): string
    {
        $id = $this->modules()->id();

        return '' === $id ? '' : $before.$id.$after;
    }
}
