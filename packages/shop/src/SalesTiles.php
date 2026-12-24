<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\Fragment;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class SalesTiles implements Fragment
{
    public function __construct(private Revenue $revenue)
    {
    }

    public function place(): string
    {
        return self::ADMIN_DASHBOARD;
    }

    public function fragment(?int $subject): array
    {
        $today = now()->setTime(0, 0);
        $tomorrow = $today->modify('+1 day');

        return ['template' => '@Shop/admin/_sales_tiles.html.twig', 'context' => ['tab' => SalesTab::KEY, 'tiles' => [
            ['label' => t('shop.sales.today'), 'totals' => $this->revenue->totals($today, $tomorrow)],
            ['label' => t('shop.sales.month'), 'totals' => $this->revenue->totals($today->modify('first day of this month'), $tomorrow)],
        ]]];
    }
}
