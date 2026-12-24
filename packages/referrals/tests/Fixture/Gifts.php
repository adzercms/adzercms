<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals\Tests\Fixture;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Referrals\Reward;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final class Gifts implements Reward
{
    public bool $given = false;

    public function terms(): ?TranslatableInterface
    {
        return $this->given ? new StaticMessage('A mug for a friend') : null;
    }

    public function earned(User $inviter): TranslatableInterface
    {
        return new StaticMessage('Two mugs');
    }

    public function brought(User $inviter, array $invited): array
    {
        return [(int) $invited[0]->getId() => new StaticMessage('A mug')];
    }
}
