<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Login\Profile;

final readonly class Launch
{
    public function __construct(public Profile $profile, public bool $writable)
    {
    }
}
