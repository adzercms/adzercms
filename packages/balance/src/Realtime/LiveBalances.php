<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Realtime;

use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Realtime\LiveEntities;

final readonly class LiveBalances implements LiveEntities
{
    public function fields(): array
    {
        return [BalanceAccount::class => ['balance']];
    }

    public function owner(object $entity): User
    {
        \assert($entity instanceof BalanceAccount);

        return $entity->getUser();
    }

    public function staff(): bool
    {
        return false;
    }
}
