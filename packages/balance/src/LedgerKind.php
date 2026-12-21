<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Ui\Titled;

interface LedgerKind extends Titled
{
    public function key(): string;

    public function money(): bool;

    public function counted(): bool;

    public function spends(): bool;
}
