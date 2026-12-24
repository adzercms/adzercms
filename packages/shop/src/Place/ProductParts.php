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
     * @param iterable<ProductCards>   $cards
     * @param iterable<ProductActions> $actions
     * @param iterable<ProductRows>    $rows
     * @param iterable<ProductSchema>  $schemas
     */
    public function __construct(
        #[AutowireIterator(ProductCards::class)]
        private iterable $cards,
        #[AutowireIterator(ProductActions::class)]
        private iterable $actions,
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
        return self::gathered($this->cards, $products, static fn (ProductCards $owner, array $products): array => $owner->parts($products));
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, list<array{template: string, context: array<string, mixed>}>>
     */
    #[AsTwigFunction('shop_product_actions')]
    public function actions(array $products): array
    {
        return self::gathered($this->actions, $products, static fn (ProductActions $owner, array $products): array => $owner->actions($products));
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, list<TranslatableInterface>>
     */
    #[AsTwigFunction('shop_row_notes')]
    public function notes(array $products): array
    {
        return self::gathered($this->rows, $products, static fn (ProductRows $owner, array $products): array => $owner->notes($products));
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

    /**
     * @template TOwner of object
     * @template TPart
     *
     * @param iterable<TOwner>                                             $owners
     * @param list<Product>                                                $products
     * @param \Closure(TOwner, non-empty-list<Product>): array<int, TPart> $give
     *
     * @return array<int, list<TPart>>
     */
    private static function gathered(iterable $owners, array $products, \Closure $give): array
    {
        if ([] === $products) {
            return [];
        }

        $gathered = [];
        foreach ($owners as $owner) {
            foreach ($give($owner, $products) as $id => $part) {
                $gathered[$id][] = $part;
            }
        }

        return $gathered;
    }
}
