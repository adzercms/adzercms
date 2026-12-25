<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Opotopo\Entity\Item;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0027
final readonly class ItemTable
{
    /** @param iterable<Catalog> $catalogs */
    public function __construct(
        private SettingsPage $page,
        #[AutowireIterator(Catalog::class)]
        private iterable $catalogs,
    ) {
    }

    /**
     * @param \Closure(Table): list<Item>                        $listed
     * @param \Closure(Item): list<string|TranslatableInterface> $reasons
     *
     * @return array{template: string, context: array<string, mixed>}|null
     */
    public function fragment(string $id, TranslatableInterface $title, Column $reason, \Closure $listed, \Closure $reasons): ?array
    {
        $table = $this->page->table($id, [Column::of('position', t('opotopo.position'), 'i.catalog', 'i.sku'), $reason], 'position');
        $items = $listed($table);
        if ([] === $items) {
            return null;
        }

        return ['template' => '@Opotopo/_items.html.twig', 'context' => [
            'heading' => $title,
            'table' => $table,
            'rows' => array_map(static fn (Item $item, ItemPage $page): array => ['item' => $item, 'page' => $page, 'reasons' => $reasons($item)], $items, $this->pages($items)),
        ]];
    }

    /**
     * @param list<Item> $items
     *
     * @return list<ItemPage>
     */
    public function pages(array $items): array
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

        return array_map(static fn (Item $item): ItemPage => $pages[$item->getCatalog()][$item->getKey()] ?? new ItemPage($item->getSku()), $items);
    }
}
