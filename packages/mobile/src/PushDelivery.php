<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use AdzerCMS\Contracts\Setting\Owner;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PushDelivery extends Owner
{
    public function ready(): bool;

    public function accepts(string $token): bool;
}
