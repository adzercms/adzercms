<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PictureHolder
{
    /** @return list<string> */
    public function pictures(): array;
}
