<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class CartPrice
{
    public function __construct(public string $price, public TranslatableInterface $condition)
    {
    }
}
