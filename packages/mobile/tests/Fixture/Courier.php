<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests\Fixture;

use AdzerCMS\Mobile\PushDelivery;

final class Courier implements PushDelivery
{
    public const PREFIX = 'courier:';

    public bool $ready = true;

    public function settingFields(): array
    {
        return [];
    }

    public function ready(): bool
    {
        return $this->ready;
    }

    public function accepts(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }
}
