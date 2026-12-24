<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Sale\CartPrice;
use AdzerCMS\Shop\Sale\Offer;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class CartLine
{
    public function __construct(public Offer $offer, public int $quantity, public ?TranslatableInterface $condition = null, public bool $selected = true)
    {
    }

    public function sum(): string
    {
        return Money::multiply($this->offer->price(), $this->quantity);
    }

    public function was(): ?string
    {
        $was = $this->offer->was();

        return null === $was ? null : Money::multiply($was, $this->quantity);
    }

    public function at(string $price): self
    {
        return new self($this->offer->at($price), $this->quantity, $this->condition, $this->selected);
    }

    public function cut(CartPrice $cut): self
    {
        return new self($this->offer->at($cut->price), $this->quantity, $cut->condition, $this->selected);
    }

    public function unselected(): self
    {
        return new self($this->offer, $this->quantity, $this->condition, false);
    }
}
