<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests\Fixture;

use AdzerCMS\Balance\LedgerKind;
use AdzerCMS\Balance\LedgerKinds;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum PurchaseKind: string implements LedgerKind, LedgerKinds
{
    case Purchase = 'purchase';
    case Gift = 'gift';

    public function key(): string
    {
        return $this->value;
    }

    public function label(): TranslatableInterface
    {
        return t($this->name);
    }

    public function money(): bool
    {
        return self::Purchase === $this;
    }

    public function counted(): bool
    {
        return self::Purchase === $this;
    }

    public function spends(): bool
    {
        return self::Purchase === $this;
    }

    public function kinds(): array
    {
        return self::cases();
    }
}
