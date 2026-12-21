<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

final readonly class DigestLine
{
    public function __construct(
        public string $text,
        public ?string $url = null,
    ) {
    }
}
