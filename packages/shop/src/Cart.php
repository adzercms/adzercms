<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Sale\CartDiscounts;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class Cart
{
    public const LIMIT = 99;
    private const KEY = 'shop.cart';

    public function __construct(
        private RequestStack $requests,
        private Products $products,
        private Offers $offers,
        private CartDiscounts $discounts,
    ) {
    }

    /** @return list<CartLine> */
    public function lines(): array
    {
        return $this->discounts->apply($this->own());
    }

    #[AsTwigFunction('cart_count')]
    public function count(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->own()));
    }

    #[AsTwigFunction('cart_holds')]
    public function holds(string $key): bool
    {
        return isset($this->held()[$key]);
    }

    /** @param list<CartLine> $lines */
    public static function total(array $lines): string
    {
        return self::summed($lines, static fn (CartLine $line): string => $line->sum());
    }

    /**
     * @param list<CartLine> $lines
     * @param list<Total>    $discounts
     *
     * @return non-empty-list<Total>
     */
    public static function totals(array $lines, array $discounts = []): array
    {
        $goods = self::total($lines);
        $regular = self::summed($lines, static fn (CartLine $line): string => $line->was() ?? $line->sum());
        if (0 !== Money::compare($regular, $goods)) {
            array_unshift($discounts, new Total(t('shop.cart.discount'), Money::sub($goods, $regular)));
        }

        return [
            ...([] === $discounts ? [] : [new Total(t('shop.cart.regular'), $regular)]),
            ...$discounts,
            new Total(t('shop.cart.total'), array_reduce($discounts, static fn (string $total, Total $discount): string => Money::add($total, $discount->sum), $regular)),
        ];
    }

    public function pick(int $id, ?int $variant, string $quantity): CartLine|Refusal
    {
        $line = $this->raise([], $id, $variant, $quantity);

        return $line instanceof Refusal ? $line : $this->discounts->apply([$line])[0];
    }

    public function add(int $id, ?int $variant, string $quantity): CartLine|Refusal
    {
        $line = $this->raise($this->held(), $id, $variant, $quantity);

        return $line instanceof Refusal ? $line : $this->put($line->offer, $line->quantity);
    }

    public function change(string $key, string $quantity, ?int $variant = null): CartLine|Refusal|null
    {
        $line = self::line($this->resolve($this->held()), $key);
        if (null === $line) {
            return null;
        }
        $product = (int) $line->offer->product->getId();
        if (0 !== (int) $quantity && null !== $variant && Offer::join($product, $variant) !== $key) {
            return $this->replace($key, $product, $variant, $quantity);
        }
        $amount = self::quantity($quantity, 0, $line->offer);

        return $amount instanceof Refusal ? $amount : $this->put($line->offer, $amount);
    }

    /** @param list<CartLine> $lines */
    public function join(array $lines): void
    {
        $held = $this->held();
        foreach ($lines as $line) {
            $key = $line->offer->key();
            $held[$key] = max($line->quantity, $held[$key] ?? 0);
        }
        $this->keep($held);
    }

    public function clear(): void
    {
        $this->keep([]);
    }

    private function replace(string $key, int $product, int $variant, string $quantity): CartLine|Refusal
    {
        $held = $this->held();
        $line = $this->raise(array_diff_key($held, [$key => 0]), $product, $variant, $quantity);
        if ($line instanceof Refusal) {
            return $line;
        }

        $kept = [];
        foreach ($held as $own => $amount) {
            if ($own === $key) {
                $kept[$line->offer->key()] = $line->quantity;
            } elseif ($own !== $line->offer->key()) {
                $kept[$own] = $amount;
            }
        }
        $this->keep($kept);

        return $line;
    }

    /** @param array<int|string, int> $held */
    private function raise(array $held, int $id, ?int $variant, string $quantity): CartLine|Refusal
    {
        $key = Offer::join($id, $variant);
        $line = self::line($this->resolve($held + [$key => 0]), $key);
        if (null === $line) {
            return new Refusal(t([] === $this->products->active([$id]) ? 'shop.refusal.gone' : 'shop.refusal.choose'));
        }
        if (null !== $line->offer->terms->refusal) {
            return $line->offer->terms->refusal;
        }
        $amount = self::quantity($quantity, 1, $line->offer);

        return $amount instanceof Refusal ? $amount : new CartLine($line->offer, min($line->offer->terms->limit, $line->quantity + $amount));
    }

    /**
     * @param array<int|string, int> $held
     *
     * @return list<CartLine>
     */
    public function read(array $held): array
    {
        return $this->discounts->apply($this->resolve($held));
    }

    /** @return list<CartLine> */
    private function own(): array
    {
        $held = $this->held();
        $lines = $this->resolve($held);
        $kept = [];
        foreach ($lines as $line) {
            $kept[$line->offer->key()] = $line->quantity;
        }
        if ($kept !== $held) {
            $this->keep($kept);
        }

        return $lines;
    }

    /**
     * @param list<CartLine>             $lines
     * @param \Closure(CartLine): string $sum
     */
    private static function summed(array $lines, \Closure $sum): string
    {
        return array_reduce($lines, static fn (string $total, CartLine $line): string => null === $line->offer->terms->refusal ? Money::add($total, $sum($line)) : $total, '0');
    }

    /**
     * @param array<int|string, int> $held
     *
     * @return list<CartLine>
     */
    private function resolve(array $held): array
    {
        if ([] === $held) {
            return [];
        }

        $products = [];
        foreach ($this->products->active(array_values(array_unique(array_map(static fn (int|string $key): int => Offer::ids((string) $key)[0], array_keys($held))))) as $product) {
            $products[(int) $product->getId()] = $product;
        }

        $offers = [];
        foreach (array_keys($held) as $key) {
            [$id, $variant] = Offer::ids((string) $key);
            $product = $products[$id] ?? null;
            $chosen = null === $variant ? null : $product?->variant($variant);
            if (null !== $product && (null === $variant ? [] === $product->getVariants() : null !== $chosen)) {
                $offers[] = new Offer($product, $chosen);
            }
        }

        return array_map(static fn (Offer $offer): CartLine => new CartLine($offer, min($held[$offer->key()], $offer->terms->limit)), $this->offers->settle($offers));
    }

    /** @param list<CartLine> $lines */
    private static function line(array $lines, string $key): ?CartLine
    {
        return array_find($lines, static fn (CartLine $line): bool => $key === $line->offer->key());
    }

    private function put(Offer $offer, int $quantity): CartLine
    {
        $held = $this->held();
        if (0 === $quantity) {
            unset($held[$offer->key()]);
        } else {
            $held[$offer->key()] = $quantity;
        }
        $this->keep($held);

        return new CartLine($offer, $quantity);
    }

    private static function quantity(string $input, int $least, Offer $offer): int|Refusal
    {
        $input = trim($input);

        return ctype_digit($input) && (int) $input >= $least && (int) $input <= $offer->terms->limit
            ? (int) $input
            : new Refusal(t('shop.refusal.quantity', ['limit' => $offer->terms->limit]));
    }

    /** @return array<int|string, int> */
    public function held(): array
    {
        $request = $this->requests->getCurrentRequest();
        if (null === $request || !$request->hasPreviousSession()) {
            return [];
        }
        $held = $request->getSession()->get(self::KEY);

        return \is_array($held) ? $held : [];
    }

    /** @param array<int|string, int> $held */
    private function keep(array $held): void
    {
        $session = $this->requests->getCurrentRequest()?->getSession();
        if ([] === $held) {
            $session?->remove(self::KEY);
        } else {
            $session?->set(self::KEY, $held);
        }
    }
}
