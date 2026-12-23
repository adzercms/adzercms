<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Photo;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PhotoDisplay
{
    public function version(): ?string;

    public function path(string $original): string;
}
