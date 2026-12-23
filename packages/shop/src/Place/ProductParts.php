<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

final readonly class ProductParts
{
    /**
     * @param iterable<ProductCards>  $cards
     * @param iterable<ProductSchema> $schemas
     */
    public function __construct(
        #[AutowireIterator(ProductCards::class)]
        private iterable $cards,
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
