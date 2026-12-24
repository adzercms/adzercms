<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class PaymentChoice
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public TranslatableInterface $label,
        public ?string $option = null,
        public ?string $template = null,
        public array $context = [],
        public ?TranslatableInterface $note = null,
    ) {
    }
}
