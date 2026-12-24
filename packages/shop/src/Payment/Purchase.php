<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\CartLine;
use Symfony\Component\HttpFoundation\InputBag;

final readonly class Purchase
{
    /**
     * @param list<CartLine>                       $lines
     * @param InputBag<bool|float|int|string>|null $sent
     */
    public function __construct(
        public ?User $buyer,
        public array $lines,
        public string $total,
        private ?InputBag $sent = null,
    ) {
    }

    /** @param array<int|string, string> $prices */
    public function at(array $prices): self
    {
        $lines = array_map(static function (CartLine $line) use ($prices): CartLine {
            $price = $prices[$line->offer->key()] ?? null;

            return null !== $price && Money::isPositive($price) && -1 === Money::compare($price, $line->offer->price()) ? $line->at($price) : $line;
        }, $this->lines);

        return new self($this->buyer, $lines, Money::sub($this->total, Money::sub(Cart::total($this->lines), Cart::total($lines))), $this->sent);
    }

    public function handsOver(): bool
    {
        return array_any($this->lines, static fn (CartLine $line): bool => !$line->offer->terms->delivered);
    }

    /** @return array<array-key, mixed>|null */
    public function input(string $key): ?array
    {
        $input = $this->sent?->all()[$key] ?? [];

        return null === $this->sent ? null : (\is_array($input) ? $input : []);
    }
}
