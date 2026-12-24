<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class Offers
{
    /** @param iterable<SaleRule> $rules */
    public function __construct(
        #[AutowireIterator(SaleRule::class)]
        private iterable $rules,
        private ShownPrices $prices,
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
        $offers = $this->prices->listed($offers);
        $priced = array_values(array_filter($offers, static fn (Offer $offer): bool => null !== $offer->listed));
        $terms = [] === $priced ? [] : $this->terms($priced);

        return array_map(static fn (Offer $offer): Offer => match (true) {
            null === $offer->listed => $offer->on(new Terms(refusal: new Refusal(t('shop.refusal.unlisted')))),
            isset($terms[$offer->key()]) => $offer->on($terms[$offer->key()]),
            default => $offer,
        }, $offers);
    }

    /**
     * @param non-empty-list<Offer> $offers
     *
     * @return array<int|string, Terms>
     */
    private function terms(array $offers): array
    {
        $user = $this->security->getUser();
        $terms = [];
        foreach ($this->rules as $rule) {
            foreach ($rule->terms($offers, $user instanceof User ? $user : null) as $key => $own) {
                $terms[$key] = isset($terms[$key]) ? $terms[$key]->with($own) : $own;
            }
        }

        return $terms;
    }

    /** @return non-empty-list<Offer> */
    public static function positions(Product $product): array
    {
        $variants = $product->getVariants();

        return [] === $variants ? [new Offer($product, null)] : array_map(static fn (Variant $variant): Offer => new Offer($product, $variant), $variants);
    }
}
