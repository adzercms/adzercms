<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;

final readonly class DiscountOffer
{
    /**
     * @param array<string, mixed>         $context
     * @param array<int|string, string>    $prices
     * @param (\Closure(Order): void)|null $step
     */
    public function __construct(
        public string $template,
        public array $context = [],
        public array $prices = [],
        public ?Refusal $refusal = null,
        public ?\Closure $step = null,
    ) {
    }
}
