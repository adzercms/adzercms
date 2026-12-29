<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Account\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;

final class OpenPolicy implements AccountPolicy
{
    public bool $registration = false;
    public bool $deletion = false;
    public ?Refusal $refused = null;
    public ?Refusal $held = null;
    /** @var array<int, Refusal> */
    public array $kept = [];

    public function registration(): bool
    {
        return $this->registration;
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return $this->deletion;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return $this->refused;
    }

    public function removalRefusals(User ...$users): array
    {
        return array_intersect_key($this->kept, array_flip(array_map(static fn (User $user): int => (int) $user->getId(), $users)));
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        return $this->held;
    }
}
