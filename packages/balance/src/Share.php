<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

final readonly class Share
{
    public function __construct(
        public ?int $payment,
        public string $kind,
        public ?int $subject,
        public string $amount,
    ) {
    }

    public function of(string $kind, ?int $subject): bool
    {
        return $this->kind === $kind && $this->subject === $subject;
    }
}
