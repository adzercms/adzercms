<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;

final readonly class Price
{
    public function __construct(public string $current, public ?string $was = null, public bool $from = false)
    {
    }

    public static function under(string $regular, string $current, bool $from = false): self
    {
        return new self($current, 1 === Money::compare($regular, $current) ? $regular : null, $from);
    }

    /** @param non-empty-list<self> $prices */
    public static function lowest(array $prices): self
    {
        $shown = array_map(static fn (self $price): string => $price->current, $prices);
        $current = array_reduce($shown, Money::least(...), $shown[0]);
        $regular = array_map(
            static fn (self $price): string => $price->was ?? $price->current,
            array_values(array_filter($prices, static fn (self $price): bool => 0 === Money::compare($price->current, $current))),
        );

        return self::under(array_reduce($regular, Money::least(...), $regular[0] ?? $current), $current, \count($regular) < \count($prices));
    }
}
