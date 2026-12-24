<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Shop\Listing\Details;
use AdzerCMS\Shop\Listing\ListingDetails;

final class Passports implements ListingDetails
{
    /** @var array<string, Details> */
    public array $given = [];

    /** @var list<int> */
    public array $asked = [];

    public function details(array $products): array
    {
        $this->asked[] = \count($products);
        $details = [];
        foreach ($products as $product) {
            if (isset($this->given[$product->getName()])) {
                $details[(int) $product->getId()] = $this->given[$product->getName()];
            }
        }

        return $details;
    }
}
