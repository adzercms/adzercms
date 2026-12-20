<?php

declare(strict_types=1);

namespace AdzerCMS\BankTransfer;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Realtime\LiveEntities;

final readonly class LiveTransfers implements LiveEntities
{
    public function fields(): array
    {
        return [Payment::class => ['status']];
    }

    public function owner(object $entity): ?User
    {
        return null;
    }

    public function staff(): bool
    {
        return true;
    }
}
