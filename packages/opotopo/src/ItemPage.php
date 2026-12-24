<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

final readonly class ItemPage
{
    public function __construct(public string $name, public ?string $url = null)
    {
    }
}
