<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Stand;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\CartLine;
use AdzerCMS\Shop\Sale\CartDiscount;
use AdzerCMS\Shop\Sale\CartPrice;
use Symfony\Component\Translation\StaticMessage;

final class Bulk implements CartDiscount
{
    public const FIRST = 'shop.bulk.first';
    public const SECOND = 'shop.bulk.second';

    public ?int $from = null;
    public int $percent = 10;

    /** @var list<list<int>> */
    public array $asked = [];

    public function prices(array $lines): array
    {
        $quantities = array_map(static fn (CartLine $line): int => $line->quantity, $lines);
        $this->asked[] = $quantities;
        if (null === $this->from || array_sum($quantities) < $this->from) {
            return [];
        }

        $prices = [];
        foreach ($lines as $line) {
            $prices[$line->offer->key()] = new CartPrice(Money::percent($line->offer->price(), (string) (100 - $this->percent)), new StaticMessage(self::condition($this->percent, $this->from)));
        }

        return $prices;
    }

    public static function condition(int $percent, int $from): string
    {
        return \sprintf('%d%% off from %d', $percent, $from);
    }
}
