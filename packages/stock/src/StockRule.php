<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\SaleRule;
use AdzerCMS\Shop\Sale\Terms;
use AdzerCMS\Stock\Entity\Level;

use function Symfony\Component\Translation\t;

final readonly class StockRule implements SaleRule
{
    public function __construct(private Levels $levels)
    {
    }

    public function terms(array $offers, ?User $user): array
    {
        $levels = $this->levels->of(array_map(static fn (Offer $offer): Product => $offer->product, $offers));

        return array_map(
            static fn (Level $level): Terms => $level->getQuantity() > 0
                ? new Terms(limit: $level->getQuantity(), left: $level->getQuantity())
                : new Terms(refusal: new Refusal(t('stock.refusal.sold_out')), left: 0),
            $levels,
        );
    }
}
