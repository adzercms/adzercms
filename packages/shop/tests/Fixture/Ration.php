<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\SaleRule;
use AdzerCMS\Shop\Sale\Terms;

final class Ration implements SaleRule
{
    public const SENIOR = 'shop.ration.senior';
    public const JUNIOR = 'shop.ration.junior';

    /** @var array<string, Terms> */
    public array $terms = [];

    /** @var list<array{list<string>, ?int}> */
    public array $asked = [];

    public function terms(array $offers, ?User $user): array
    {
        $this->asked[] = [array_map(static fn (Offer $offer): string => $offer->name(), $offers), $user?->getId()];
        $own = [];
        foreach ($offers as $offer) {
            if (isset($this->terms[$offer->name()])) {
                $own[$offer->key()] = $this->terms[$offer->name()];
            }
        }

        return $own;
    }
}
