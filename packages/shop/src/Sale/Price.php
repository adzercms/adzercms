<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

final readonly class Price
{
    public function __construct(public string $current, public ?string $was = null, public bool $from = false)
    {
    }
}
