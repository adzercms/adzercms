<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Composer;

final readonly class Scope
{
    /** @param list<string>|null $only */
    public function __construct(public ?array $only = null)
    {
    }

    /** @param array<mixed> $root */
    public static function of(array $root): self
    {
        $declared = array_filter([$root['available-packages'] ?? null, $root['available-package-patterns'] ?? null], \is_array(...));
        if ([] === $declared && !isset($root['metadata-url']) && [] === ($root['packages'] ?? null)) {
            return new self([]);
        }

        return new self([] === $declared ? null : array_values(array_unique(array_filter(array_merge(...array_map(array_values(...), array_values($declared))), \is_string(...)))));
    }

    public function holds(string $name): bool
    {
        return null === $this->only || array_any($this->only, static fn (string $held): bool => 1 === preg_match('{^'.str_replace('\*', '.*', preg_quote($held)).'$}i', $name));
    }
}
