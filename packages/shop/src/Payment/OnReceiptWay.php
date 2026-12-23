<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\ShopSettings;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 20)]
final readonly class OnReceiptWay implements PaymentWay
{
    public const KEY = 'receipt';

    public function __construct(private Settings $settings)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('shop.payment.receipt');
    }

    public function prepaid(): bool
    {
        return false;
    }

    public function choices(Purchase $purchase): array
    {
        return $this->settings->on(ShopSettings::ON_RECEIPT) ? [new PaymentChoice($this->label())] : [];
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        return Pledge::of();
    }

    public function cancel(Order $order, \Closure $write): Cancellation
    {
        $write();

        return new Cancellation();
    }
}
