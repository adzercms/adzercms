<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Login\Profile;

use function Symfony\Component\Clock\now;

final readonly class Launch
{
    public const LIFETIME = 3600;

    public function __construct(public Profile $profile, public bool $writable, private int $at, public string $start = '')
    {
    }

    public function fresh(): bool
    {
        return $this->at >= now()->getTimestamp() - self::LIFETIME;
    }
}
