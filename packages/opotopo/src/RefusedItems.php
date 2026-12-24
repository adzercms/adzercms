<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Opotopo\Entity\Item;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0027
final readonly class RefusedItems implements Fragment
{
    public const TABLE = 'refused';

    /** @param iterable<Catalog> $catalogs */
    public function __construct(
        private SettingsPage $page,
        private ItemRegistry $items,
        #[AutowireIterator(Catalog::class)]
        private iterable $catalogs,
    ) {
    }

    public function place(): string
    {
        return SettingsPage::place();
    }

    public function fragment(?int $subject): ?array
    {
        $table = $this->page->table(self::TABLE, [
            Column::of('position', t('opotopo.position'), 'i.catalog', 'i.sku'),
            Column::of('reason', t('opotopo.refused.reason'), 'i.error', 'i.id'),
        ], 'position');
        $items = $this->items->refused($table);

        return [] === $items ? null : ['template' => '@Opotopo/_refused.html.twig', 'context' => ['table' => $table, 'rows' => $this->shown($items)]];
    }

    /**
     * @param list<Item> $items
     *
     * @return list<array{item: Item, page: ItemPage}>
     */
    public function shown(array $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            $keys[$item->getCatalog()][] = $item->getKey();
        }

        $pages = [];
        foreach ($this->catalogs as $catalog) {
            $name = $catalog->name();
            if ($catalog instanceof ItemPages && isset($keys[$name])) {
                $pages[$name] = $catalog->pages($keys[$name]);
            }
        }

        return array_map(static fn (Item $item): array => [
            'item' => $item,
            'page' => $pages[$item->getCatalog()][$item->getKey()] ?? new ItemPage($item->getSku()),
        ], $items);
    }
}
