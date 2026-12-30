<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Entity\AccountBalance;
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
            'SELECT COALESCE(SUM(order_balance.amount), 0) FROM %s order_balance WHERE order_balance.account = %s AND order_balance.currency = \'%s\'',
            AccountBalance::class,
            $user,
            Money::CURRENCY,
        ), weight: 210)];
    }

    public function cells(array $subjects): array
    {
        $cells = [];
        foreach ($this->users->findBy(['id' => $subjects]) as $user) {
            $account = $this->accounts->of($user);
            $foreign = array_diff_key($account->getBalances(), [Money::CURRENCY => null]);
            $cell = $this->cell($account->getBalance(), Money::CURRENCY, array_map($this->cell(...), array_values($foreign), array_keys($foreign)));
            $cells[(int) $user->getId()] = [self::BALANCE => $cell];
        }

        return $cells;
    }

    /** @param list<Cell> $more */
    private function cell(string $balance, string $currency, array $more = []): Cell
    {
        return new Cell($this->sums->of($balance, $currency), min(0, Money::compare($balance, '0')), true, more: $more);
    }

    public function search(string $term): array
    {
        return [];
    }
}
