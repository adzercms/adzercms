<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

enum AppIcon: string
{
    case Small = 'small';
    case Large = 'large';
    case Masked = 'masked';
    case Apple = 'apple';

    public function side(): int
    {
        return match ($this) {
            self::Small => 192,
            self::Large, self::Masked => 512,
            self::Apple => 180,
        };
    }

    public function masked(): bool
    {
        return self::Masked === $this || self::Apple === $this;
    }
}
