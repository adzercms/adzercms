<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Core\Composer\Localized;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Setting\Catalog;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type Texts array{source: string, translations: array<string, string>}
 * @phpstan-type Described array{name: string, package: ?string, guide: ?string, title: Texts, description: Texts, bundle: class-string<Module>, namespace: string}
 */
final readonly class AssembledModules
{
    public const DESCRIBED = 'adzercms.admin.modules';

    /** @param array<string, Described> $described */
    public function __construct(
        #[Autowire(param: self::DESCRIBED)]
        private array $described,
        private Catalog $settings,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
    ) {
    }

    /** @return array<string, array{name: string, package: ?string, guide: ?string, title: Localized, kind: Kind, description: Localized, namespace: string}> */
    public function modules(): array
    {
        return array_map(static fn (array $module): array => [
            'name' => $module['name'],
            'package' => $module['package'],
            'guide' => $module['guide'],
            'title' => new Localized(...$module['title']),
            'kind' => $module['bundle']::kind(),
            'description' => new Localized(...$module['description']),
            'namespace' => $module['namespace'],
        ], $this->described);
    }

    /** @return list<string> keys of the modules with settings of their own */
    public function configurable(): array
    {
        return array_keys($this->settings->modules());
    }

    // ACMS-CORE-1393
    /**
     * @param array<string, class-string> $bundles
     *
     * @return array<string, Described>
     */
    public static function describe(array $bundles): array
    {
        $registry = Registry::installed();
        $namespaces = (new Bundles($bundles))->namespaces();
        $written = [];
        foreach (array_keys($namespaces) as $bundle) {
            $package = $registry->find(Registry::key($bundle))?->package;
            if (null !== $package && ModuleGuides::written($package)) {
                $written[$package] = Registry::lowerKey($bundle);
            }
        }

        $modules = [];
        foreach ($namespaces as $bundle => $namespace) {
            $name = Registry::key($bundle);
            $installed = $registry->find($name);
            $title = $installed?->title->fallback($name);
            $modules[Registry::lowerKey($bundle)] = [
                'name' => $name,
                'package' => $installed?->package,
                'guide' => $written[$installed->package ?? ''] ?? $written[$installed->guide ?? ''] ?? null,
                'title' => ['source' => $title->source ?? $name, 'translations' => $title->translations ?? []],
                'description' => ['source' => $installed->description->source ?? '', 'translations' => $installed->description->translations ?? []],
                'bundle' => $bundle,
                'namespace' => $namespace,
            ];
        }

        return $modules;
    }

    public function schema(string $namespace): ?\DateTimeImmutable
    {
        $prefix = $namespace.'\\Migrations\\Version';
        $applied = null;

        foreach ($this->migrations->getMetadataStorage()->getExecutedMigrations()->getItems() as $migration) {
            $version = (string) $migration->getVersion();

            if (str_starts_with($version, $prefix) && (null === $applied || $version > $applied)) {
                $applied = $version;
            }
        }

        return null === $applied ? null : (\DateTimeImmutable::createFromFormat('!YmdHis', substr($applied, \strlen($prefix))) ?: null);
    }
}
