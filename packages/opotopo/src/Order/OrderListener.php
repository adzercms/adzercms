<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// ACMS-OTO-0016
#[AutoconfigureTag]
interface OrderListener
{
    public function changed(FulfillmentResponseDto $fulfillment): void;

    public function fulfillment(string $purchaseId): ?string;
}
