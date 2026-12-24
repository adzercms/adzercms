<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Stand;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\Receipt;

trait Goods
{
    protected function category(string $name, int $position = 1, ?Category $parent = null): Category
    {
        $category = new Category($name, $position, $parent);
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    /** @param array<string, string> $variants */
    protected function product(Category $category, string $name, ?string $price = '300', array $variants = [], bool $active = true, int $position = 1, ?string $description = null): Product
    {
        $product = new Product($category, $name);
        $product->change($category, $name, $description, $active);
        $product->place($position);
        $product->vary($price, array_map(
            static fn (int|string $label, string $amount): array => ['id' => null, 'name' => (string) $label, 'price' => $amount],
            array_keys($variants),
            array_values($variants),
        ));
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    protected function activate(Product $product, bool $active): void
    {
        $product = $this->reread($product);
        $product->change($product->getCategory(), $product->getName(), $product->getDescription(), $active);
        $this->em->flush();
    }

    protected function sell(Product $product, int $quantity = 1, OrderStatus $status = OrderStatus::New, bool $paid = true, ?User $buyer = null): Order
    {
        $order = new Order('Анна', '79991234567', null, Receipt::Pickup, 'center', 'Ленина, 1', null, null, OnReceiptWay::KEY, null, '900.00', $buyer);
        $order->hold($product, $product->getName(), null, '100.00', $quantity);
        if ($paid) {
            $order->settle();
        }
        $order->stage($status);
        $this->em->persist($order);
        $this->em->flush();

        return $order;
    }
}
