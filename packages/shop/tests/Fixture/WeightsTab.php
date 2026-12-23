<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Shop\Place\Places;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\StaticMessage;

final readonly class WeightsTab implements Tabs
{
    public function __construct(private Weights $weights)
    {
    }

    public function page(): string
    {
        return Places::ADMIN_PRODUCTS;
    }

    public function tabs(?int $subject): array
    {
        return $this->weights->ready ? [new Tab(Weights::KEY, new StaticMessage(Weights::TITLE), 10, 7)] : [];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return Weights::part('tab');
    }
}
