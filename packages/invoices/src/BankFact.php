<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class BankFact
{
    public function __construct(
        public TranslatableInterface $label,
        public ?TranslatableInterface $value,
    ) {
    }
}
