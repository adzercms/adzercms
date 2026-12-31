<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

// ACMS-UI-0273
enum ChartTone: int
{
    case Accent = 1;
    case Orange = 2;
    case Green = 3;
    case Violet = 4;
    case Rose = 5;
    case Teal = 6;
    case Yellow = 7;

    // ACMS-UI-0274
    public const self PROCESSOR = self::Green;
    public const self MEMORY = self::Accent;
    public const self DISK = self::Orange;

    public static function at(int $place): self
    {
        $tones = self::cases();

        return $tones[$place % \count($tones)];
    }
}
