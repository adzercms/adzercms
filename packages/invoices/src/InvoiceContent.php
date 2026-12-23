<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\Entity\Invoice;

/** @phpstan-import-type Item from Invoice */
final readonly class InvoiceContent
{
    /** @param list<Item> $items */
    public function __construct(public string $purpose, public array $items, public bool $acted = true)
    {
    }

    public function amount(): string
    {
        return array_reduce($this->items, static fn (string $sum, array $item): string => Money::add($sum, Money::multiply($item['price'], $item['quantity'])), '0');
    }
}
