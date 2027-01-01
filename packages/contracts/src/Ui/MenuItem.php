<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class MenuItem
{
    /**
     * @param list<string>              $routes
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public string $route,
        public TranslatableInterface $label,
        public int $weight,
        public array $routes = [],
        public ?TranslatableInterface $group = null,
        public ?int $count = null,
        public bool $dialog = false,
        public ?string $icon = null,
        public ?string $value = null,
        public array $parameters = [],
        public ?string $fragment = null,
        public ?AdminSection $section = null,
        public ?TranslatableInterface $tab = null,
        public bool $bar = false,
    ) {
    }

    public function drawn(MenuIcon $icon): self
    {
        return new self(...[...get_object_vars($this), 'icon' => $icon->value]);
    }
}
