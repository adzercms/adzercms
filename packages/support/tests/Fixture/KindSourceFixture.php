<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Tests\Fixture;

use AdzerCMS\Support\TicketKindSource;

final class KindSourceFixture implements TicketKindSource
{
    public function kinds(): array
    {
        return KindFixture::cases();
    }
}
