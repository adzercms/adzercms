<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Opotopo\Entity\Item;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0031
final readonly class RemarkedItems implements Fragment
{
    public const TABLE = 'remarked';

    public function __construct(private ItemTable $table, private ItemRegistry $items)
    {
    }

    public function place(): string
    {
        return SettingsPage::place();
    }

    public function fragment(?int $subject): ?array
    {
        return $this->table->fragment(
            self::TABLE,
            t('opotopo.remarked.title'),
            Column::of('remark', t('opotopo.remarked.remark'), 'i.syncedAt', 'i.id'),
            $this->items->remarked(...),
            self::remarks(...),
        );
    }

    /** @return list<TranslatableInterface> */
    private static function remarks(Item $item): array
    {
        $remarks = $item->getRemarks();
        $brand = $remarks['unknownBrand'] ?? null;
        $attributes = $remarks['unknownAttributes'] ?? null;

        return array_values(array_filter([
            \is_string($brand) ? t('opotopo.remarked.brand', ['brand' => $brand]) : null,
            \is_array($attributes) ? t('opotopo.remarked.attributes', ['attributes' => implode(', ', array_filter($attributes, is_string(...)))]) : null,
            isset($remarks['unsupportedModel3dUrl']) ? t('opotopo.remarked.model') : null,
        ]));
    }
}
