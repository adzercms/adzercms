<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Controller\Admin\FinanceController;
use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Currencies;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Sums;
use Symfony\Bundle\SecurityBundle\Security;

use function Symfony\Component\Translation\t;

final readonly class BalanceMenu implements Menu
{
    public function __construct(
        private Security $security,
        private BalanceAccounts $accounts,
        private Currencies $currencies,
        private Sums $sums,
    ) {
    }

    public function items(Area $area): array
    {
        return [Area::Admin === $area
            ? new MenuItem(FinanceController::PAGE, t('balance.menu.finance'), 400, [FinanceController::PAGE], icon: 'banknote')
            : new MenuItem(BalanceController::PAGE, t('balance.title'), 820, [BalanceController::PAGE], icon: 'card', value: $this->left(), bar: true)];
    }

    private function left(): ?string
    {
        $user = $this->security->getUser();
        $currency = $this->currencies->current();

        return $user instanceof User ? $this->sums->of($this->accounts->of($user)->getBalance($currency), $currency) : null;
    }
}
