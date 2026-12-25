<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Form\CategoryForm;
use AdzerCMS\Shop\Form\CategorySection;
use AdzerCMS\Shop\Form\SectionPanel;

final readonly class CategoryCommodity implements CategorySection
{
    public function key(): string
    {
        return CommodityField::KEY;
    }

    public function stored(Category $category): array
    {
        return [$category->getCommodityCode()];
    }

    public function panel(CategoryForm $form): SectionPanel
    {
        return self::field($form)->panel($form->category, $form->parent);
    }

    public function check(CategoryForm $form): array
    {
        return self::field($form)->check();
    }

    public function save(CategoryForm $form, Category $category): void
    {
        self::field($form)->save($category);
    }

    private static function field(CategoryForm $form): CommodityField
    {
        return CommodityField::of($form->input(CommodityField::KEY));
    }
}
