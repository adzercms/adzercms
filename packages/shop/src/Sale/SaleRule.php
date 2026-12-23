<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface SaleRule
{
    /**
     * @param non-empty-list<Offer> $offers
     *
     * @return array<int|string, Terms>
     */
    public function terms(array $offers, ?User $user): array;
}
