<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests\Fixture;

use AdzerCMS\Mobile\Section;

final class Studio implements Section
{
    /** @var array<string, mixed> */
    public array $data = [];

    public function data(): array
    {
        return $this->data;
    }
}
