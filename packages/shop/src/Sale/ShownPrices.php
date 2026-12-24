<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\Entity\Product;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

// ACMS-SHOP-0290
final readonly class ShownPrices
{
    /** @var \WeakMap<QueryBuilder, string> */
    private \WeakMap $expressions;

    /** @param iterable<PriceList> $lists */
    public function __construct(
        #[AutowireIterator(PriceList::class, exclude: OwnPrices::class)]
        private iterable $lists,
        private OwnPrices $own,
    ) {
        $this->expressions = new \WeakMap();
    }

    #[AsTwigFunction('shop_currency')]
    public function currency(): string
    {
        return $this->list()->currency() ?? $this->own->currency();
    }

    /**
     * @param array<Product> $products
     *
     * @return array<int|string, Price>
     */
    #[AsTwigFunction('shop_prices')]
    public function of(array $products): array
    {
        $listed = [];
        foreach ($products as $product) {
            $listed[(int) $product->getId()] = $product;
        }

        return [] === $listed ? [] : $this->list()->prices(array_values($listed));
    }

    /**
     * @param list<Offer> $offers
     *
     * @return ($offers is non-empty-list<Offer> ? non-empty-list<Offer> : list<Offer>)
     */
    public function listed(array $offers): array
    {
        $prices = $this->of(array_map(static fn (Offer $offer): Product => $offer->product, $offers));

        return array_map(static fn (Offer $offer): Offer => new Offer($offer->product, $offer->variant, $prices[$offer->key()] ?? null, $offer->terms), $offers);
    }

    public function expression(QueryBuilder $products): string
    {
        return $this->expressions[$products] ??= $this->list()->expression($products);
    }

    private function list(): PriceList
    {
        foreach ($this->lists as $list) {
            if (null !== $list->currency()) {
                return $list;
            }
        }

        return $this->own;
    }
}
