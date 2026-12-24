<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

final readonly class Stored
{
    /** @param array<array-key, mixed> $values */
    public function __construct(public string $record, public array $values)
    {
    }
}
