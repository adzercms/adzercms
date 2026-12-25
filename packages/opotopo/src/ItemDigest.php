<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Opotopo\Entity\Item;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\DigestSection;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class ItemDigest implements DigestSection
{
    public function __construct(
        private ItemRegistry $items,
        private ItemTable $table,
        private SettingsPage $page,
    ) {
    }

    public function lines(): array
    {
        $refused = $this->page->url(RefusedItems::TABLE);
        $items = $this->items->failed();

        return array_map(static fn (Item $item, ItemPage $page): DigestLine => new DigestLine(t('opotopo.digest.line', [
            'name' => $page->name,
            'sku' => $item->getSku(),
            'reason' => $item->refusal(),
        ]), $refused), $items, $this->table->pages($items));
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('opotopo.digest.summary', ['count' => $count]);
    }
}
