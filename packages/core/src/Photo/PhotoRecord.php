<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Photo;

interface PhotoRecord
{
    /** @return array<string, string> */
    public static function photoPlaces(): array;
}
