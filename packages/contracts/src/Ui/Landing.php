<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

// ACMS-UI-0243
interface Landing
{
    public function leads(): bool;

    /** @return array{route: string, params: array<string, string|int>}|null */
    public function landing(int $subject): ?array;

    // ACMS-UI-0245
    public function group(int $subject): ?TranslatableInterface;
}
