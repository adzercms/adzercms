<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;

final class OrderRefused extends \RuntimeException
{
    public function __construct(public readonly Refusal $refusal)
    {
        parent::__construct('A module refused the order');
    }
}
