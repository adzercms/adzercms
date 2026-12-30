<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Setting;

use Symfony\Contracts\Translation\TranslatableInterface;

// ACMS-CORE-1383
final readonly class Section
{
    /** @param list<string> $screens the admin pages the fields rule: a page by its route, a tab as <page>/<tab> */
    public function __construct(
        public string $key,
        public TranslatableInterface $label,
        public array $screens = [],
    ) {
    }
}
