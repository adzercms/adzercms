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

    public function __construct(private Ledger $ledger)
    {
    }

    public function kinds(): array
    {
        return [EntryKind::Payment, EntryKind::Adjustment];
    }

    public function fields(): array
    {
        return ['template' => '@Balance/admin/_entry_movement.html.twig', 'context' => ['at' => now()->format(self::MOMENT)]];
    }

    public function enter(User $user, LedgerKind $kind, string $amount, Request $request): TranslatableInterface|Refusal
    {
        $comment = trim($request->request->getString('comment'));
        $at = \DateTimeImmutable::createFromFormat(self::MOMENT, $request->request->getString('at'));
        if ('' === $comment || false === $at) {
            return new Refusal(t('balance.refusal.entry'));
        }

        $this->ledger->operator($user, $kind, $amount, $comment, $at);

        return t('balance.entry.done', ['amount' => Money::rubles($amount)]);
    }
}
