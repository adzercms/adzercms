<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

final readonly class Subject
{
    public function __construct(public int $id, public string $description)
    {
    }
}
