<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;

final readonly class BuyerPolicy implements AccountPolicy
{
    public function __construct(private ShopSettings $settings)
    {
    }

    public function registration(): bool
    {
        return $this->settings->registered();
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return $this->settings->registered();
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function removalRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): void
    {
    }
}
