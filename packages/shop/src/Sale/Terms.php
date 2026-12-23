<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Shop\Cart;

final readonly class Terms
{
    public function __construct(
        public int $limit = Cart::LIMIT,
        public ?string $price = null,
        public ?Refusal $refusal = null,
        public bool $delivered = true,
        public ?ItemSubject $subject = null,
    ) {
    }

    public function with(self $junior): self
    {
        return new self(
            min($this->limit, $junior->limit),
            $this->price ?? $junior->price,
            $this->refusal ?? $junior->refusal,
            $this->delivered && $junior->delivered,
            $this->subject ?? $junior->subject,
        );
    }
}
