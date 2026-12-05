<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface Section
{
    /** @return array<string, mixed> */
    public function data(): array;
}
