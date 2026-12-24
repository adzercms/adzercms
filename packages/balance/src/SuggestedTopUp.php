<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface SuggestedTopUp
{
    public function amount(User $user, string $currency): string;
}
