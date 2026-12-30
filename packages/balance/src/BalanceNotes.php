<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// ACMS-BAL-0022
#[AutoconfigureTag]
interface BalanceNotes
{
    /**
     * @param list<User> $users
     *
     * @return array<int, string> the notes in brackets after the balance by the ids of the users
     */
    public function ofUsers(array $users): array;
}
