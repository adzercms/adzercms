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

        return Requirements::ordered($rows, $chosen, self::HELD);
    }
}
