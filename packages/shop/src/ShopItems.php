<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Shop\Controller\Cabinet\PurchaseController;

use function Symfony\Component\Translation\t;

final readonly class ShopItems implements Menu
{
    public function __construct(private Orders $orders)
    {
    }

    public function items(Area $area): array
    {
        return Area::Admin === $area
            ? [
                new MenuItem('admin_shop_products', t('shop.menu.products'), 300, ['admin_shop_product', 'admin_shop_categories', 'admin_shop_category'], icon: 'package'),
                new MenuItem('admin_shop_orders', t('shop.menu.orders'), 310, ['admin_shop_order'], count: $this->orders->counts()[OrderStatus::New->value] ?? 0, icon: 'cart'),
            ]
            : [new MenuItem(PurchaseController::LIST, t('shop.menu.orders'), 200, icon: 'cart')];
    }
}
