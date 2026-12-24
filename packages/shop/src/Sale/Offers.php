<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

final readonly class Offers
{
    /** @param iterable<SaleRule> $rules */
    public function __construct(
        #[AutowireIterator(SaleRule::class)]
        private iterable $rules,
        private Security $security,
    ) {
    }

    /** @return non-empty-list<Offer> */
    public function of(Product $product): array
    {
        return $this->settle(self::positions($product));
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, non-empty-list<Offer>>
     */
    #[AsTwigFunction('shop_offers')]
    public function each(array $products): array
    {
        $listed = [];
        foreach ($products as $product) {
            $listed[(int) $product->getId()] = $product;
        }

        $offers = [];
        foreach ($this->settle(array_merge(...array_map(self::positions(...), array_values($listed)))) as $offer) {
            $offers[(int) $offer->product->getId()][] = $offer;
        }

        return $offers;
    }

    /**
     * @param list<Offer> $offers
     *
     * @return ($offers is non-empty-list<Offer> ? non-empty-list<Offer> : list<Offer>)
     */
    public function settle(array $offers): array
    {
        if ([] === $offers) {
            return [];
        }

        $user = $this->security->getUser();
        $terms = [];
        foreach ($this->rules as $rule) {
            foreach ($rule->terms($offers, $user instanceof User ? $user : null) as $key => $own) {
                $terms[$key] = isset($terms[$key]) ? $terms[$key]->with($own) : $own;
            }
        }

        return array_map(static fn (Offer $offer): Offer => isset($terms[$offer->key()]) ? new Offer($offer->product, $offer->variant, $terms[$offer->key()]) : $offer, $offers);
    }

    /** @return non-empty-list<Offer> */
    private static function positions(Product $product): array
    {
        $variants = $product->getVariants();

        return [] === $variants ? [new Offer($product, null)] : array_map(static fn (Variant $variant): Offer => new Offer($product, $variant), $variants);
    }
}
