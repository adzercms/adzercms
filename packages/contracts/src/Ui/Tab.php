<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Tab
{
    // ACMS-UI-0258
    /** @param list<string> $routes */
    public function __construct(
        public string $key,
        public TranslatableInterface $label,
        public int $weight,
        public ?int $count = null,
        public ?string $route = null,
        public array $routes = [],
    ) {
    }
}
