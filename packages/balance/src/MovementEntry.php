<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class MovementEntry implements OperatorEntry
{
    public const MOMENT = 'Y-m-d\TH:i';

    private const CURRENCY = 'currency';

    public function __construct(
        private Ledger $ledger,
        private Currencies $currencies,
        private BalanceAccounts $accounts,
    ) {
    }

    public function kinds(): array
    {
        return [EntryKind::Payment, EntryKind::Adjustment];
    }

    public function fields(User $user): array
    {
        return ['template' => '@Balance/admin/_entry_movement.html.twig', 'context' => [
            'at' => now()->format(self::MOMENT),
            'currencies' => $this->offered($user),
        ]];
    }

    public function enter(User $user, LedgerKind $kind, string $amount, Request $request): TranslatableInterface|Refusal
    {
        $comment = trim($request->request->getString('comment'));
        $at = \DateTimeImmutable::createFromFormat(self::MOMENT, $request->request->getString('at'));
        if ('' === $comment || false === $at) {
            return new Refusal(t('balance.refusal.entry'));
        }

        $currency = $request->request->getString(self::CURRENCY, Money::CURRENCY);
        if (!\in_array($currency, $this->offered($user), true)) {
            return new Refusal(t('balance.refusal.currency'));
        }

        $this->ledger->operator($user, $kind, $amount, $comment, $at, $currency);

        return t('balance.entry.done', ['amount' => Money::of($amount, $currency)]);
    }

    /** @return list<string> */
    private function offered(User $user): array
    {
        return array_values(array_unique([...$this->currencies->used(), ...array_keys($this->accounts->of($user)->getBalances())]));
    }
}
