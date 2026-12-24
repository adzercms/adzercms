<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class DigestLine
{
    public function __construct(
        public TranslatableInterface $text,
        public ?string $url = null,
    ) {
    }
}
