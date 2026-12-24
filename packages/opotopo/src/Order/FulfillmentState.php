<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Ui\Badged;
use Opotopo\SellerApi\Api\Model\FulfillmentStatus;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum FulfillmentState: string implements Badged
{
    case Pending = FulfillmentStatus::PENDING;
    case Shipped = FulfillmentStatus::SHIPPED;
    case Ready = FulfillmentStatus::READY_FOR_PICKUP;
    case Delivered = FulfillmentStatus::DELIVERED;
    case Received = FulfillmentStatus::RECEIVED;
    case Cancelled = FulfillmentStatus::CANCELLED;

    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Pending => t('opotopo.state.pending'),
            self::Shipped => t('opotopo.state.shipped'),
            self::Ready => t('opotopo.state.ready'),
            self::Delivered => t('opotopo.state.delivered'),
            self::Received => t('opotopo.state.received'),
            self::Cancelled => t('opotopo.state.cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Shipped, self::Ready, self::Delivered => 'secondary',
            self::Received => 'success',
            self::Cancelled => 'danger',
        };
    }
}
