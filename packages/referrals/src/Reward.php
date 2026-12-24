<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface Reward
{
    public function terms(): ?TranslatableInterface;

    public function earned(User $inviter): TranslatableInterface;

    /**
     * @param list<User> $invited
     *
     * @return array<int, TranslatableInterface>
     */
    public function brought(User $inviter, array $invited): array;
}
