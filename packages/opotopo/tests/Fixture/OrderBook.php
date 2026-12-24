<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests\Fixture;

use AdzerCMS\Opotopo\Order\OrderListener;
use Opotopo\SellerApi\Api\Model\FulfillmentItemDto;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;

final class OrderBook implements OrderListener
{
    /** @var list<string> */
    public array $heard = [];

    /** @var array<string, string> */
    private array $purchases = [];

    public function changed(FulfillmentResponseDto $fulfillment): void
    {
        $this->heard[] = $fulfillment->id.' '.$fulfillment->status;
        $this->purchases += array_fill_keys(array_map(static fn (FulfillmentItemDto $item): string => $item->id, $fulfillment->items), $fulfillment->id);
    }

    public function fulfillment(string $purchaseId): ?string
    {
        return $this->purchases[$purchaseId] ?? null;
    }
}
