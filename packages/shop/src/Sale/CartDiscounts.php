<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\CartLine;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class CartDiscounts
{
    /** @param iterable<CartDiscount> $discounts */
    public function __construct(
        #[AutowireIterator(CartDiscount::class)]
        private iterable $discounts,
    ) {
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return ($lines is non-empty-list<CartLine> ? non-empty-list<CartLine> : list<CartLine>)
     */
    public function apply(array $lines): array
    {
        $sold = array_values(array_filter($lines, static fn (CartLine $line): bool => $line->selected && null === $line->offer->terms->refusal));
        if ([] === $sold) {
            return $lines;
        }

        $least = [];
        foreach ($sold as $line) {
            $least[$line->offer->key()] = $line->offer->price();
        }
        $cuts = [];
        foreach ($this->discounts as $discount) {
            foreach ($discount->prices($sold) as $key => $cut) {
                if (isset($least[$key]) && Money::isPositive($cut->price) && -1 === Money::compare($cut->price, $least[$key])) {
                    $least[$key] = $cut->price;
                    $cuts[$key] = $cut;
                }
            }
        }

        return array_map(static fn (CartLine $line): CartLine => isset($cuts[$line->offer->key()]) ? $line->cut($cuts[$line->offer->key()]) : $line, $lines);
    }
}
