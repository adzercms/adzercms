<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Core\Composer\Artifacts;
use AdzerCMS\Core\Composer\Package;
use AdzerCMS\Core\Composer\Repositories;
use AdzerCMS\Core\Composer\Scope;
use Composer\InstalledVersions;
use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function Symfony\Component\Clock\now;

final readonly class Catalog
{
    private const SNAPSHOT = 'core.modules.catalog';
    private const LIFETIME = 604800;
    private const AGE = '-1 day';
    private const DOWN_AGE = '-15 minutes';
    private const DEV = 'dev';

    /** @param array<string, class-string> $bundles */
    public function __construct(
        private Repositories $repositories,
        private Snapshot $snapshot,
        private Sources $sources,
        private Artifacts $artifacts,
        private Marks $marks,
        private Store $store,
        private StoreImages $images,
        #[Autowire('%kernel.bundles%')]
        private array $bundles,
    ) {
    }

    public function due(): bool
    {
        $held = $this->held();

        return null === $held['at']
            || $held['at'] <= now()->modify([] === $held['down'] ? self::AGE : self::DOWN_AGE)
            || $held['fingerprint'] !== $this->fingerprint();
    }

    public function row(string $name): ?CatalogRow
    {
        return array_values(array_filter($this->rows()['rows'], static fn (CatalogRow $row): bool => $name === $row->name))[0] ?? null;
    }

    /** @return array<string, array{type: string, url: string, only?: non-empty-list<string>}> */
    public function entries(): array
    {
        return $this->sources->entries($this->scopes());
    }

    /** @return list<string> */
    public function refresh(): array
    {
        $fingerprint = $this->fingerprint();
        $kept = $this->held();
        $held = $kept['packages'];
        $marks = $this->marks->passed();
        $sources = $this->sources->repositories();
        $zipped = $this->artifacts->packages();
        $names = [];
        $down = [];
        foreach ($sources as $source) {
            $listed = $this->repositories->names($source, Registry::TYPE);
            if (null === $listed) {
                $down[] = $source->url;
            }
            array_push($names, ...$listed ?? []);
        }

        $libraries = self::libraries();
        $taken = static fn (string $name, Package $package): bool => Registry::TYPE === $package->type || \in_array($name, $libraries, true);
        $names = array_values(array_diff(array_unique([...$names, ...$libraries]), array_keys($zipped)));
        $lookup = $this->repositories->lookup($sources, $names);
        $rows = array_filter(
            $held,
            static fn (array $row, string $name): bool => \in_array($row['repository'], $down, true) || (\in_array($name, $names, true) && !$lookup->decided($name)),
            \ARRAY_FILTER_USE_BOTH,
        );
        foreach ($lookup->packages as $name => $package) {
            if (null !== $package && $taken($name, $package)) {
                $rows[$name] = ['package' => $package, 'repository' => $lookup->sources[$name]];
            }
        }
        foreach ($zipped as $name => $package) {
            if ($taken($name, $package)) {
                $rows[$name] = ['package' => $package, 'repository' => Artifacts::REPOSITORY];
            }
        }
        ksort($rows);
        $down = array_values(array_unique([...$down, ...$lookup->down]));
        $url = $this->store->url();
        $store = $this->store->read($url, $kept['extensions']);
        if (null === $store) {
            $down[] = $url;
            $store = $url === $kept['extensions']?->url ? $kept['extensions'] : null;
        }
        $store = $this->images->copied($store, $kept['extensions']);
        $marked = null === $marks ? $kept['marks'] : array_intersect_key($marks, $rows + array_flip(InstalledVersions::getInstalledPackagesByType(Registry::TYPE)));
        $this->snapshot->write(self::SNAPSHOT, ['packages' => $rows, 'down' => $down, 'fingerprint' => $fingerprint, 'marks' => $marked, 'extensions' => $store, 'scopes' => $this->scopes()], self::LIFETIME);

        return null === $marks ? [...$down, Marks::REGISTRY] : $down;
    }

    /** @return array{rows: list<CatalogRow>, down: list<string>} */
    public function rows(): array
    {
        $held = $this->held();
        $registry = Registry::installed();
        $kinds = [];
        foreach ($registry->kinds() as $kind) {
            $kinds[$kind->key()] = $kind;
        }

        $marks = $held['marks'];
        $entries = $held['extensions']->entries ?? [];
        $newer = array_filter(self::installed(), static fn (string $installed, string $name): bool => isset($held['packages'][$name]) && self::newer($held['packages'][$name]['package'], $installed, InstalledVersions::getReference($name)), \ARRAY_FILTER_USE_BOTH);
        $engine = array_any(array_keys($newer), Registry::engine(...));
        $rows = [];
        foreach ($held['packages'] as $name => $row) {
            if (Registry::TYPE !== $row['package']->type) {
                continue;
            }
            $kind = self::kind($row['package']->kind, $kinds);
            $rows[$name] = new CatalogRow($name, $row['package'], $kind, $row['package']->version, null, $row['repository'], false, self::marked($marks, $name, $row['package']->reference), false, false, false, null, self::type($kind, $entries[$name] ?? null), $entries[$name]->demo ?? null, self::copies($entries[$name] ?? null));
        }
        foreach (array_unique(InstalledVersions::getInstalledPackagesByType(Registry::TYPE)) as $name) {
            $installed = (string) InstalledVersions::getPrettyVersion($name);
            $offered = $held['packages'][$name] ?? null;
            $manifest = null === $offered ? Registry::manifest($name) : [];
            $module = $registry->package($name);
            $kind = $module->kind ?? CoreKind::Feature;
            $rows[$name] = new CatalogRow(
                $name,
                $offered['package'] ?? Package::manifest(\is_array($manifest) ? $manifest : [], $installed),
                $kind,
                $offered['package']->version ?? null,
                $installed,
                $offered['repository'] ?? null,
                null !== $module && \in_array($module->bundle, $this->bundles, true),
                self::marked($marks, $name, $offered['package']->reference ?? null),
                self::marked($marks, $name, InstalledVersions::getReference($name)),
                isset($newer[$name]),
                isset($newer[$name]) || ($engine && Registry::engine($name)),
                $module?->key,
                self::type($kind, $entries[$name] ?? null),
                $entries[$name]->demo ?? null,
                self::copies($entries[$name] ?? null),
            );
        }
        $positions = array_flip(array_keys($entries));
        $rows = array_values($rows);
        usort($rows, static fn (CatalogRow $left, CatalogRow $right): int => [$positions[$left->name] ?? \PHP_INT_MAX, $left->name] <=> [$positions[$right->name] ?? \PHP_INT_MAX, $right->name]);

        return ['rows' => $rows, 'down' => $held['down']];
    }

    private static function type(Kind|string $kind, ?StoreEntry $entry): ExtensionType
    {
        return $entry->type ?? match ($kind) {
            CoreKind::Theme => ExtensionType::Theme,
            CoreKind::Feature => ExtensionType::Module,
            default => ExtensionType::Integration,
        };
    }

    /** @return list<string> */
    private static function copies(?StoreEntry $entry): array
    {
        return array_values(array_filter($entry->images ?? []));
    }

    private static function newer(Package $offered, string $installed, ?string $reference): bool
    {
        $branch = self::DEV === VersionParser::parseStability($offered->version);

        if ($branch !== (self::DEV === VersionParser::parseStability($installed))) {
            return false;
        }

        if ($branch) {
            return null !== $offered->reference && $offered->reference !== $reference;
        }
        $parser = new VersionParser();

        return Comparator::greaterThan($parser->normalize($offered->version), $parser->normalize($installed));
    }

    /** @param array<string, list<string>> $marks */
    private static function marked(array $marks, string $name, ?string $reference): bool
    {
        return null !== $reference && \in_array($reference, $marks[$name] ?? [], true);
    }

    /** @return array<string, string> */
    private static function installed(): array
    {
        $root = InstalledVersions::getRootPackage()['name'];
        $installed = [];
        foreach ([...InstalledVersions::getInstalledPackagesByType(Registry::TYPE), ...array_filter(InstalledVersions::getInstalledPackages(), Registry::engine(...))] as $name) {
            $version = InstalledVersions::getPrettyVersion($name);
            if (null !== $version && $root !== $name) {
                $installed[$name] = $version;
            }
        }
        ksort($installed);

        return $installed;
    }

    /** @return list<string> */
    private static function libraries(): array
    {
        return array_values(array_diff(array_keys(self::installed()), InstalledVersions::getInstalledPackagesByType(Registry::TYPE)));
    }

    private function fingerprint(): string
    {
        $installed = [];
        foreach (self::installed() as $name => $version) {
            $installed[$name] = InstalledVersions::getReference($name) ?? $version;
        }

        return hash('xxh128', serialize([$this->sources->fingerprint(), $installed, $this->store->url()]));
    }

    /** @return array<string, Scope> */
    private function scopes(): array
    {
        $held = $this->held()['scopes'];
        $scopes = [];
        foreach ($this->sources->repositories() as $source) {
            $scopes[$source->url] = $this->repositories->scope($source) ?? $held[$source->url] ?? new Scope();
        }

        return $scopes;
    }

    /** @return array{at: ?\DateTimeImmutable, packages: array<string, array{package: Package, repository: string}>, down: list<string>, fingerprint: ?string, marks: array<string, list<string>>, extensions: ?StoreDocument, scopes: array<string, Scope>} */
    private function held(): array
    {
        $held = $this->snapshot->read(self::SNAPSHOT);
        $taken = $held['rows'] ?? [];
        $packages = [];
        foreach (\is_array($taken['packages'] ?? null) ? $taken['packages'] : [] as $name => $row) {
            if (\is_array($row) && ($row['package'] ?? null) instanceof Package && \is_string($row['repository'] ?? null)) {
                $packages[(string) $name] = ['package' => $row['package'], 'repository' => $row['repository']];
            }
        }
        $down = \is_array($taken['down'] ?? null) ? array_values(array_filter($taken['down'], \is_string(...))) : [];
        $marks = [];
        foreach (\is_array($taken['marks'] ?? null) ? $taken['marks'] : [] as $name => $references) {
            if (\is_array($references)) {
                $marks[(string) $name] = array_values(array_filter($references, \is_string(...)));
            }
        }

        return [
            'at' => $held['at'] ?? null,
            'packages' => $packages,
            'down' => $down,
            'fingerprint' => \is_string($taken['fingerprint'] ?? null) ? $taken['fingerprint'] : null,
            'marks' => $marks,
            'extensions' => ($taken['extensions'] ?? null) instanceof StoreDocument ? $taken['extensions'] : null,
            'scopes' => \is_array($taken['scopes'] ?? null) ? array_filter($taken['scopes'], static fn (mixed $scope): bool => $scope instanceof Scope) : [],
        ];
    }

    /** @param array<string, Kind> $kinds */
    private static function kind(?string $key, array $kinds): Kind|string
    {
        return null === $key ? CoreKind::Feature : $kinds[$key] ?? $key;
    }
}
