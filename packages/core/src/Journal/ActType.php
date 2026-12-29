<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

// ACMS-CORE-1375
final class ActType extends StringType
{
    public const NAME = 'act';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return $value instanceof Act ? (string) $value : null;
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Act
    {
        return \is_string($value) ? Act::from($value) : null;
    }
}
