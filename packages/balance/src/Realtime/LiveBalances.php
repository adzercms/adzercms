<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Realtime;

use AdzerCMS\Balance\Entity\AccountBalance;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Realtime\LiveEntities;

final readonly class LiveBalances implements LiveEntities
{
    public function fields(): array
    {
        return [AccountBalance::class => ['amount']];
    }

    public function owner(object $entity): User
    {
        \assert($entity instanceof AccountBalance);

        return $entity->getAccount()->getUser();
    }

    public function staff(): bool
    {
        return false;
    }
}
