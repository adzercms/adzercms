<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\Controller\Admin\FinanceController;
use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuGroup;
use AdzerCMS\Contracts\Ui\MenuItem;

use function Symfony\Component\Translation\t;

final readonly class BalanceMenu implements Menu
{
    public function items(Area $area): array
    {
        return [Area::Admin === $area
            ? new MenuItem(FinanceController::PAGE, t('balance.menu.finance'), 600, [FinanceController::PAGE], MenuGroup::Money)
            : new MenuItem(BalanceController::PAGE, t('balance.title'), 820, [BalanceController::PAGE], t('core.menu.record'), icon: 'card')];
    }
}
