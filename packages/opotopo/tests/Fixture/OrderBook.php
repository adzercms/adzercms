<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests\Fixture;

use AdzerCMS\Opotopo\Order\OrderListener;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;

final class OrderBook implements OrderListener
{
    /** @var list<string> */
    public array $heard = [];

    public function changed(FulfillmentResponseDto $fulfillment): void
    {
        $this->heard[] = $fulfillment->id.' '.$fulfillment->status;
    }

    public function revoked(string $purchaseId): void
    {
        $this->heard[] = 'revoked '.$purchaseId;
    }
}
