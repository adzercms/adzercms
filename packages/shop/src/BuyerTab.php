<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class BuyerTab implements Tabs
{
    public const string KEY = 'orders';

    public function __construct(private Orders $orders)
    {
    }

    public function page(): string
    {
        return self::ADMIN_USER;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('shop.menu.orders'), 120, $this->orders->countOf((int) $subject))];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => '@Shop/admin/_orders.html.twig', 'context' => $this->orders->of((int) $subject, $request, AdminEntry::User->route(), $sticky)];
    }
}
