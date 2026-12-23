<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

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
        $variants = $product->getVariants();

        return $this->settle([] === $variants ? [new Offer($product, null)] : array_map(static fn (Variant $variant): Offer => new Offer($product, $variant), $variants));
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
}
