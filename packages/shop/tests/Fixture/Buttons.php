<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Shop\Place\ProductActions;

final class Buttons implements ProductActions
{
    public const SENIOR = 'shop.buttons.senior';
    public const JUNIOR = 'shop.buttons.junior';

    public bool $ready = false;

    /** @var list<int> */
    public array $asked = [];

    public function __construct(private readonly string $name)
    {
    }

    public function actions(array $products): array
    {
        $this->asked[] = \count($products);

        return $this->ready ? [(int) $products[0]->getId() => Weights::part($this->name)] : [];
    }
}
