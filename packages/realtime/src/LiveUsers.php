<?php

declare(strict_types=1);

namespace AdzerCMS\Realtime;

use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;

final readonly class LiveUsers implements LiveEntities
{
    public function fields(): array
    {
        return [User::class => ['status'], CabinetNotice::class => []];
    }

    public function owner(object $entity): User
    {
        return match (true) {
            $entity instanceof User => $entity,
            $entity instanceof CabinetNotice => $entity->getUser(),
            default => throw new \LogicException(\sprintf('Not an entity of a user: %s', $entity::class)),
        };
    }

    public function staff(): bool
    {
        return false;
    }
}
