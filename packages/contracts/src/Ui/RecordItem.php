<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class RecordItem
{
    /** @param array<string, string|int> $parameters */
    public function __construct(
        public RecordGroup $group,
        public TranslatableInterface $label,
        public int $weight,
        public string $route,
        public array $parameters = [],
    ) {
    }
}
