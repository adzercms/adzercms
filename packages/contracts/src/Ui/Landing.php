<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

// ACMS-UI-0243
interface Landing
{
    public function leads(): bool;

    /** @return array{route: string, params: array<string, string|int>}|null */
    public function landing(int $subject): ?array;
}
