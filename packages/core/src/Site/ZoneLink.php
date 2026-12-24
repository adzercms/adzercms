<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Core\Account\LanguageName;

final readonly class ZoneLink
{
    public function __construct(public LanguageName $language, public string $address)
    {
    }
}
