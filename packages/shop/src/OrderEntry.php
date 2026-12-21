<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\LedgerKind;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum OrderEntry: string implements LedgerKind
{
    case Purchase = OrderReceipts::SERIES;

    public function key(): string
    {
        return $this->value;
    }

    public function label(): TranslatableInterface
    {
        return t('shop.ledger.'.$this->value);
    }

    public function money(): bool
    {
        return true;
    }

    public function counted(): bool
    {
        return true;
    }

    public function spends(): bool
    {
        return true;
    }
}
