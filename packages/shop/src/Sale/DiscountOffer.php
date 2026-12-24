<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class DiscountOffer
{
    /**
     * @param array<string, mixed>         $context
     * @param array<int|string, string>    $prices
     * @param (\Closure(Order): void)|null $step
     */
    public function __construct(
        public TranslatableInterface $title,
        public string $template,
        public array $context = [],
        public array $prices = [],
        public ?Refusal $refusal = null,
        public ?\Closure $step = null,
    ) {
    }
}
