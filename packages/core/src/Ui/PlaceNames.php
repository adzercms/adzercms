<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

final readonly class PlaceNames
{
    public const string PLACE = '/\{([^{}]*)\}/u';

    /** @param array<array-key, string> $names */
    public function __construct(private array $names)
    {
    }

    /** @return list<string> */
    public function offered(): array
    {
        return array_values(array_unique($this->names));
    }

    public function shown(string $text): string
    {
        return self::replaced($text, fn (string $place): string => $this->names[$place] ?? '');
    }

    public function kept(string $text): string
    {
        return self::replaced($text, fn (string $place): string => (string) $this->key($place));
    }

    public function unknown(string $text): ?string
    {
        preg_match_all(self::PLACE, $text, $places);

        return array_find(array_map(trim(...), $places[1]), fn (string $place): bool => '' !== $place && null === $this->key($place));
    }

    private function key(string $name): int|string|null
    {
        $collator = new \Collator('root');
        $collator->setStrength(\Collator::PRIMARY);

        return array_find_key($this->names, static fn (string $known): bool => 0 === $collator->compare($known, trim($name)));
    }

    /** @param \Closure(string): string $place */
    private static function replaced(string $text, \Closure $place): string
    {
        return (string) preg_replace_callback(self::PLACE, static fn (array $found): string => '{'.$place($found[1]).'}', $text);
    }
}
