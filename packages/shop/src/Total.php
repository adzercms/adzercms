<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Total
{
    public function __construct(public TranslatableInterface $label, public string $sum)
    {
    }
}
