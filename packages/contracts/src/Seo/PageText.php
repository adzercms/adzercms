<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Seo;

final readonly class PageText
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
    ) {
    }
}
