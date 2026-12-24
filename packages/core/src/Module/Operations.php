<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Build\PreviewMark;
use AdzerCMS\Core\Composer\Source;
use AdzerCMS\Core\Entity\ModuleOperation;
use AdzerCMS\Core\Repository\ModuleOperationRepository;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class Operations
{
    public function __construct(
        private ModuleOperationRepository $operations,
        private EntityManagerInterface $em,
        private Catalog $catalog,
        private Sources $sources,
        private Tree $tree,
        private PreviewMark $mark,
    ) {
    }

    /** @return list<ModuleAction> */
    public function actions(CatalogRow $row): array
    {
        $update = $row->updatable ? [ModuleAction::Update] : [];
        $preview = CoreKind::Theme === $row->kind && !$this->previewed($row) ? [ModuleAction::Preview] : [];

        return match (true) {
            null === $row->installed => [ModuleAction::Install],
            $row->selected && CoreKind::Admin === $row->kind => $update,
            $row->selected => [...$update, ModuleAction::Disable, ModuleAction::Remove],
            default => [...$update, ModuleAction::Enable, ...$preview, ModuleAction::Remove],
        };
    }

    public function previewed(CatalogRow $row): bool
    {
        return CoreKind::Theme === $row->kind && null !== $row->installed && !$row->selected && null !== $row->key && $this->mark->ready() === $row->key;
    }

    /** @param list<CatalogRow> $rows */
    public static function replaced(CatalogRow $row, array $rows): ?string
    {
        if (!$row->kind instanceof Kind || !$row->kind->single()) {
            return null;
        }
        foreach ($rows as $other) {
            if ($other->selected && $other->name !== $row->name && $other->kind === $row->kind) {
                return $other->name;
            }
        }

        return null;
    }

    public function refusal(string $package, ModuleAction $action): ?Refusal
    {
        $row = $this->catalog->row($package);
        if (null === $row || !\in_array($action, $this->actions($row), true)) {
            return new Refusal(t('core.module.refusal.action'));
        }
        if (ModuleAction::Preview === $action) {
            return is_dir(Registry::path($package).Registry::MIGRATIONS) ? new Refusal(t('core.module.refusal.migrations')) : null;
        }

        $providers = ModuleAction::Install === $action ? $this->providers($package) : [];
        if ($providers instanceof Refusal) {
            return $providers;
        }
        $rows = ($row->selected ? $action->disables() : $action->enables()) ? [$row, ...$providers] : [];
        $kinds = array_filter(array_column($rows, 'kind'), static fn (Kind|string $kind): bool => $kind instanceof Kind);

        return $this->tree->refusal(...array_unique(array_map(static fn (Kind $kind): string => $kind->environment(), array_values($kinds))));
    }

    /** @return list<CatalogRow>|Refusal */
    public function providers(string $package): array|Refusal
    {
        $rows = array_column($this->catalog->rows()['rows'], null, 'name');
        $ordered = Requirements::ordered($rows, [$package], array_keys(array_filter($rows, static fn (CatalogRow $row): bool => $row->selected)));

        return $ordered instanceof Refusal ? $ordered : array_values(array_filter(
            array_map(static fn (string $name): CatalogRow => $rows[$name], array_diff($ordered, [$package])),
            static fn (CatalogRow $row): bool => CoreKind::Feature !== $row->kind && null === $row->installed,
        ));
    }

    public function file(string $package, ModuleAction $action): ?Refusal
    {
        $outcome = $this->filed($package, $action);

        return $outcome instanceof Refusal ? $outcome : null;
    }

    public function order(string $package, ModuleAction $action): ModuleOperation|Refusal|null
    {
        $down = array_intersect($this->catalog->refresh(), array_map(static fn (Source $source): string => $source->url, $this->sources->repositories()));
        $row = $this->catalog->row($package);
        $action = ModuleAction::Install === $action && null !== $row?->installed && !$row->selected ? ModuleAction::Enable : $action;
        $current = ModuleAction::Update === $action && null !== $row?->installed && !$row->updatable;
        if ([] !== $down && ($current || null === $row)) {
            return new Refusal(t('core.module.refusal.sources', ['sources' => implode(', ', $down)]));
        }

        return $current ? null : $this->filed($package, $action);
    }

    private function filed(string $package, ModuleAction $action): ModuleOperation|Refusal
    {
        $refusal = $this->refusal($package, $action);
        if (null !== $refusal) {
            return $refusal;
        }
        if (null !== $this->operations->open($package)) {
            return new Refusal(t('core.module.refusal.open', ['package' => $package]));
        }

        $operation = new ModuleOperation($package, $action);
        $this->em->persist($operation);
        $this->em->flush();

        return $operation;
    }
}
