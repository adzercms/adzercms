<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ProductSections
{
    /** @param iterable<ProductSection> $sections */
    public function __construct(
        #[AutowireIterator(ProductSection::class)]
        private iterable $sections,
    ) {
    }

    /** @return array<string, array<array-key, mixed>> */
    public function stored(Product $product): array
    {
        $values = [];
        foreach ($this->sections as $section) {
            $values[$section->key()] = $section->stored($product);
        }

        return $values;
    }

    /** @return array<string, SectionPanel> */
    public function panels(ProductForm $form): array
    {
        $panels = [];
        foreach ($this->sections as $section) {
            $panel = $section->panel($form);
            if (null !== $panel) {
                $panels[$section->key()] = $panel;
            }
        }

        return $panels;
    }

    /** @return array<string, array<string, Refusal>> */
    public function check(ProductForm $form): array
    {
        $refusals = [];
        foreach ($this->sections as $section) {
            $refusals[$section->key()] = $section->check($form);
        }

        return $refusals;
    }

    /** @param array<int, Variant> $variants */
    public function save(ProductForm $form, array $variants): void
    {
        foreach ($this->sections as $section) {
            $section->save($form, $variants);
        }
    }
}
