<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class ProductParts
{
    /**
     * @param iterable<ProductCards>  $cards
     * @param iterable<ProductRows>   $rows
     * @param iterable<ProductSchema> $schemas
     */
    public function __construct(
        #[AutowireIterator(ProductCards::class)]
        private iterable $cards,
        #[AutowireIterator(ProductRows::class)]
        private iterable $rows,
        #[AutowireIterator(ProductSchema::class)]
        private iterable $schemas,
    ) {
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, list<array{template: string, context: array<string, mixed>}>>
     */
    #[AsTwigFunction('shop_card_parts')]
    public function cards(array $products): array
    {
        if ([] === $products) {
            return [];
        }

        $parts = [];
        foreach ($this->cards as $owner) {
            foreach ($owner->parts($products) as $id => $part) {
                $parts[$id][] = $part;
            }
        }

        return $parts;
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, list<TranslatableInterface>>
     */
    #[AsTwigFunction('shop_row_notes')]
    public function notes(array $products): array
    {
        if ([] === $products) {
            return [];
        }

        $notes = [];
        foreach ($this->rows as $owner) {
            foreach ($owner->notes($products) as $id => $note) {
                $notes[$id][] = $note;
            }
        }

        return $notes;
    }

    /** @return array<string, mixed> */
    #[AsTwigFunction('shop_product_properties')]
    public function properties(Product $product): array
    {
        $properties = [];
        foreach ($this->schemas as $schema) {
            $properties = array_merge_recursive($properties, $schema->properties($product));
        }

        return $properties;
    }
}
