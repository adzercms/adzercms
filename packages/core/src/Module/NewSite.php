<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Composer\Repositories;
use Composer\Semver\Semver;

use function Symfony\Component\Translation\t;

final readonly class NewSite
{
    public const HELD = ['adzercms/admin', 'adzercms/cabinet', 'adzercms/theme'];

    private const CORE = 'adzercms/core';

    public function __construct(private Catalog $catalog)
    {
    }

    public static function runs(string $php): bool
    {
        $manifest = Registry::manifest(self::CORE);
        $constraint = \is_array($manifest) ? $manifest['require']['php'] ?? null : null;

        return \is_string($constraint) && Semver::satisfies($php, $constraint);
    }

    /** @return list<CatalogRow> */
    public function modules(): array
    {
        return array_values(array_filter(
            $this->catalog->rows()['rows'],
            static fn (CatalogRow $row): bool => CoreKind::Feature === $row->kind && Repositories::PACKAGIST === $row->repository && !\in_array($row->name, self::HELD, true),
        ));
    }

    /**
     * @param list<string> $chosen
     *
     * @return list<string>|Refusal the chosen packages with the required ones, requirements first
     */
    public function composition(array $chosen): array|Refusal
    {
        if ([] !== array_diff($chosen, array_column($this->modules(), 'name'))) {
            return new Refusal(t('core.module.refusal.action'));
        }

        $rows = [];
        foreach ($this->catalog->rows()['rows'] as $row) {
            if (Repositories::PACKAGIST === $row->repository || \in_array($row->name, self::HELD, true)) {
                $rows[$row->name] = $row;
            }
        }

        $seen = array_fill_keys(self::HELD, true);
        $ordered = [];
        foreach ($chosen as $name) {
            $refusal = self::place($name, $rows, $chosen, $seen, $ordered);
            if (null !== $refusal) {
                return $refusal;
            }
        }

        return $ordered;
    }

    /**
     * @param array<string, CatalogRow> $rows
     * @param list<string>              $chosen
     * @param array<string, true>       $seen
     * @param list<string>              $ordered
     */
    private static function place(string $name, array $rows, array $chosen, array &$seen, array &$ordered): ?Refusal
    {
        if (isset($seen[$name])) {
            return null;
        }
        $seen[$name] = true;

        foreach ($rows[$name]->package->requires as $required) {
            $package = isset($rows[$required]) ? $required : null;
            if (null === $package && 1 === preg_match(Registry::IMPLEMENTATION, $required, $kind)) {
                $providers = array_keys(array_filter($rows, static fn (CatalogRow $row): bool => $kind[1] === $row->package->kind));
                $taken = array_values(array_intersect($providers, [...array_keys($seen), ...$chosen]));
                $package = $taken[0] ?? (1 === \count($providers) ? $providers[0] : null);
                if (null === $package) {
                    return new Refusal(t('core.module.refusal.provider', ['package' => $name, 'packages' => implode(', ', $providers ?: [$required])]));
                }
            }
            $refusal = null === $package ? null : self::place($package, $rows, $chosen, $seen, $ordered);
            if (null !== $refusal) {
                return $refusal;
            }
        }
        $ordered[] = $name;

        return null;
    }
}
