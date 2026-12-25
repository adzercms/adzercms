<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductSection;
use AdzerCMS\Shop\Form\SectionPanel;

final readonly class ProductCommodity implements ProductSection
{
    public function key(): string
    {
        return CommodityField::KEY;
    }

    public function stored(Product $product): array
    {
        return [$product->getCommodityCode()];
    }

    public function panel(ProductForm $form): SectionPanel
    {
        return self::field($form)->panel($form->product, $form->category);
    }

    public function check(ProductForm $form): array
    {
        return self::field($form)->check();
    }

    public function save(ProductForm $form, array $variants): void
    {
        self::field($form)->save($form->product);
    }

    private static function field(ProductForm $form): CommodityField
    {
        return CommodityField::of($form->input(CommodityField::KEY));
    }
}
