<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface RegistrationLink
{
    /** @return array<string, string> */
    public function parameters(): array;
}
