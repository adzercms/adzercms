<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Opotopo\Changes;
use AdzerCMS\Shop\OffersChanged;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ListingChanges
{
    public function __construct(private Changes $changes)
    {
    }

    public function __invoke(OffersChanged $event): void
    {
        $this->changes->note(ShopListings::NAME, $event->keys);
    }
}
