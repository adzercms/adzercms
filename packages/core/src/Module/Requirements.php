<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;

use function Symfony\Component\Translation\t;

final readonly class Requirements
{
    /**
     * @param array<string, CatalogRow> $rows
     * @param list<string>              $chosen
     * @param list<string>              $held
     *
     * @return list<string>|Refusal the chosen packages with the required ones beyond the held, requirements first
     */
    public static function ordered(array $rows, array $chosen, array $held): array|Refusal
    {
        $seen = array_fill_keys($held, true);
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
