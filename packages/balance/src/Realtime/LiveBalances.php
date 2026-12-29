<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Realtime;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Entity\AccountBalance;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Realtime\LiveEntities;

final readonly class LiveBalances implements LiveEntities
{
    public function __construct(private BalanceAccounts $accounts)
    {
    }

    public function fields(): array
    {
        return [AccountBalance::class => ['amount'], Payment::class => ['status']];
    }

    public function owner(object $entity): ?User
    {
        if ($entity instanceof Payment) {
            $payer = $entity->getPayer();

            return null === $payer ? null : $this->accounts->findByNumber($payer);
        }

        \assert($entity instanceof AccountBalance);

        return $entity->getAccount()->getUser();
    }

    public function staff(): bool
    {
        return false;
    }
}
