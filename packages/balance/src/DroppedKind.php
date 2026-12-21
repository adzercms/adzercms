<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class DroppedKind implements LedgerKind
{
    public function __construct(private string $key)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): TranslatableInterface
    {
        return t('balance.kind.dropped', ['key' => $this->key]);
    }

    public function money(): bool
    {
        return false;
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
