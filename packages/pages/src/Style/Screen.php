<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

enum Screen: string
{
    case Desktop = 'desktop';
    case TabletWide = 'tablet-wide';
    case Tablet = 'tablet';
    case Phone = 'phone';
    case PhoneNarrow = 'phone-narrow';

    public function width(): ?int
    {
        return match ($this) {
            self::Desktop => null,
            self::TabletWide => 1199,
            self::Tablet => 959,
            self::Phone => 639,
            self::PhoneNarrow => 479,
        };
    }

    public function start(): int
    {
        $narrower = self::cases()[(int) array_search($this, self::cases(), true) + 1] ?? null;

        return null === $narrower ? 0 : (int) $narrower->width() + 1;
    }
}
