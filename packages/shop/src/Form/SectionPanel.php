<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class SectionPanel
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public ?TranslatableInterface $title = null,
        public ?string $template = null,
        public array $context = [],
        public ?string $row = null,
        public ?string $price = null,
    ) {
    }
}
