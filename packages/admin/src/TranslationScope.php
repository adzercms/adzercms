<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use Symfony\Contracts\Translation\TranslatableInterface;

interface TranslationScope
{
    /** @return array{label: TranslatableInterface, route?: string, parameters?: array<string, string|int>}|null */
    public function place(string $domain, string $message): ?array;
}
