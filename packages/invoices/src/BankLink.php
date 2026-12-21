<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

final readonly class BankLink
{
    /** @param list<BankFact> $facts */
    public function __construct(
        public bool $ready,
        public ?bool $consented,
        public array $facts,
        public ?string $fault,
        public ?\DateTimeImmutable $faultAt,
    ) {
    }
}
