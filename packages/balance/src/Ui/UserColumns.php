<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Contracts\Ui\Cell;
use AdzerCMS\Contracts\Ui\Column;
use AdzerCMS\Contracts\Ui\Columns;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Sums;

use function Symfony\Component\Translation\t;

final readonly class UserColumns implements Columns
{
    private const BALANCE = 'balance';

    public function __construct(
        private UserRepository $users,
        private BalanceAccounts $accounts,
        private Sums $sums,
    ) {
    }

    public function listing(): string
    {
        return self::ADMIN_USERS;
    }

    public function columns(): array
    {
        return [new Column(self::BALANCE, t('balance.title'), static fn (string $user): string => \sprintf(
            'SELECT order_balance.balance FROM %s order_balance WHERE order_balance.user = %s',
            BalanceAccount::class,
            $user,
        ))];
    }

    public function cells(array $subjects): array
    {
        $users = $this->users->findBy(['id' => $subjects]);
        $this->accounts->load($users);

        $cells = [];
        foreach ($users as $user) {
            $balance = $this->accounts->of($user)->getBalance();
            $cells[(int) $user->getId()] = [self::BALANCE => new Cell($this->sums->rubles($balance), min(0, Money::compare($balance, '0')), true)];
        }

        return $cells;
    }

    public function search(string $term): array
    {
        return [];
    }
}
