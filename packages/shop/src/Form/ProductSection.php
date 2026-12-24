<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ProductSection
{
    public function key(): string;

    /** @return array<array-key, mixed> */
    public function stored(Product $product): array;

    public function panel(ProductForm $form): ?SectionPanel;

    /** @return array<string, Refusal> */
    public function check(ProductForm $form): array;

    /** @param array<int, Variant> $variants */
    public function save(ProductForm $form, array $variants): void;
}
