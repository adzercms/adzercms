<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Notice\Fixture;

use AdzerCMS\Contracts\Notice\Advertising;

enum HouseEvent: string implements Advertising
{
    case Sale = 'house.event.sale';
    case Closing = 'house.event.closing';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return '@Core/notice/message';
    }

    public function awaited(): bool
    {
        return false;
    }

    public function advertising(): bool
    {
        return self::Sale === $this;
    }
}
