<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Core\Entity\User;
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
