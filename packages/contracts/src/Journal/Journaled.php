<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Journal;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Journaled
{
    /** @param array<string, string> $labels */
    public function __construct(
        public string $kind,
        public bool $everyone = false,
        public ?string $value = null,
        public array $labels = [],
    ) {
    }
}
