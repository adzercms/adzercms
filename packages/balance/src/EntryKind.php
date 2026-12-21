<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum EntryKind: string implements LedgerKind
{
    case Payment = 'payment';
    case Adjustment = 'adjustment';
    case Carryover = 'carryover';

    public function key(): string
    {
        return $this->value;
    }

    public function label(): TranslatableInterface
    {
        return t('balance.kind.'.$this->value);
    }

    public function money(): bool
    {
        return self::Carryover !== $this;
    }

    public function counted(): bool
    {
        return true;
    }

    public function spends(): bool
    {
        return false;
    }
}
