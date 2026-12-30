<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\BalanceNotes;
use AdzerCMS\Balance\Entity\AccountBalance;
use AdzerCMS\Contracts\Ui\Cell;
use AdzerCMS\Contracts\Ui\Column;
use AdzerCMS\Contracts\Ui\Columns;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Sums;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

final readonly class UserColumns implements Columns
{
    private const BALANCE = 'balance';

    /** @param iterable<BalanceNotes> $notes */
    public function __construct(
        private UserRepository $users,
        private BalanceAccounts $accounts,
        private Sums $sums,
        #[AutowireIterator(BalanceNotes::class)]
        private iterable $notes,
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
        $users = $this->users->findBy(['id' => $subjects]);
        $notes = [];
        foreach ($this->notes as $module) {
            $notes += $module->ofUsers($users);
        }

        $cells = [];
        foreach ($users as $user) {
            $id = (int) $user->getId();
            $account = $this->accounts->of($user);
            $foreign = array_diff_key($account->getBalances(), [Money::CURRENCY => null]);
            $more = array_map($this->cell(...), array_values($foreign), array_keys($foreign));
            $cells[$id] = [self::BALANCE => $this->cell($account->getBalance(), Money::CURRENCY, $notes[$id] ?? null, $more)];
        }

        return $cells;
    }

    /** @param list<Cell> $more */
    private function cell(string $balance, string $currency, ?string $note = null, array $more = []): Cell
    {
        return new Cell($this->sums->of($balance, $currency), min(0, Money::compare($balance, '0')), true, $note, more: $more);
    }

    public function search(string $term): array
    {
        return [];
    }
}
