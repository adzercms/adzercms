<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Opotopo\Entity\Item;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0027
final readonly class RefusedItems implements Fragment
{
    public const TABLE = 'refused';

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
            t('opotopo.refused.title'),
            Column::of('reason', t('opotopo.refused.reason'), 'i.error', 'i.id'),
            $this->items->refused(...),
            static fn (Item $item): array => [$item->refusal()],
        );
    }
}
