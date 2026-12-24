<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Contracts\Seo\Page;

final readonly class Head
{
    /** @param array<string, string> $alternates */
    public function __construct(
        public ?Page $page,
        public string $canonical,
        public bool $indexed,
        public ?string $title = null,
        public ?string $description = null,
        public array $alternates = [],
    ) {
    }
}
