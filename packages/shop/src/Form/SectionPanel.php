<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class SectionPanel
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public TranslatableInterface $title,
        public string $template,
        public array $context = [],
        public ?string $row = null,
    ) {
    }
}
