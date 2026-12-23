<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;

final readonly class Pledge
{
    /**
     * @param array<string, Refusal>                             $refusals
     * @param (\Closure(Order, \Closure(): void): ?Refusal)|null $step
     */
    private function __construct(public ?Refusal $refusal = null, public array $refusals = [], private ?\Closure $step = null)
    {
    }

    /** @param (\Closure(Order, \Closure(): void): ?Refusal)|null $step */
    public static function of(?\Closure $step = null): self
    {
        return new self(step: $step);
    }

    public static function refused(Refusal $refusal): self
    {
        return new self($refusal);
    }

    /** @param non-empty-array<string, Refusal> $refusals */
    public static function mistyped(array $refusals): self
    {
        return new self(refusals: $refusals);
    }

    /** @param \Closure(): void $write */
    public function take(Order $order, \Closure $write): ?Refusal
    {
        if (null !== $this->step) {
            return ($this->step)($order, $write);
        }
        $write();

        return null;
    }
}
