<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class CatalogPanel
{
    /**
     * @param array<string, mixed>   $context
     * @param list<CatalogCondition> $conditions
     */
    public function __construct(
        public string $template,
        public array $context = [],
        public array $conditions = [],
        public ?TranslatableInterface $title = null,
        public ?string $order = null,
        public ?TranslatableInterface $ranking = null,
    ) {
    }

    // ACMS-SHOP-0323
    public function ranked(TranslatableInterface $ranking): self
    {
        return new self($this->template, ['ranking' => $ranking] + $this->context, $this->conditions, $this->title, $this->order, $ranking);
    }
}
