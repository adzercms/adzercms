<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Tab
{
    // ACMS-UI-0258, ACMS-CORE-1384
    /**
     * @param list<string> $routes
     * @param ?object      $owner  a service of the module whose settings rule the tab, without it — of the tabs
     */
    public function __construct(
        public string $key,
        public TranslatableInterface $label,
        public int $weight,
        public ?int $count = null,
        public ?string $route = null,
        public array $routes = [],
        public ?object $owner = null,
    ) {
    }
}
