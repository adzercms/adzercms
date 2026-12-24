<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\Spending;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\PaymentService;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class ShopSettings implements Owner
{
    public const PICKUP = 'shop.pickup';
    public const DELIVERY = 'shop.delivery';
    public const DELIVERY_PRICE = 'shop.delivery_price';
    public const ONLINE = 'shop.online';
    public const BALANCE = 'shop.balance';
    public const ON_RECEIPT = 'shop.on_receipt';
    public const PAYMENT_DAYS = 'shop.payment_days';
    public const REGISTRATION = 'shop.registration';
    private const DEFAULT_PAYMENT_DAYS = 3;

    /** @param iterable<PickupPoints> $sources */
    public function __construct(
        private Settings $settings,
        #[AutowireIterator(PickupPoints::class)]
        private iterable $sources,
        private ?PaymentService $acquiring = null,
        private ?Spending $spending = null,
    ) {
    }

    public function settingFields(): array
    {
        return array_values(array_filter([
            new Field(self::PICKUP, t('shop.setting.pickup'), Type::Toggle),
            OwnPoints::field(),
            new Field(self::DELIVERY, t('shop.setting.delivery'), Type::Toggle),
            new Field(self::DELIVERY_PRICE, t('shop.setting.delivery_price'), Type::Decimal),
            null === $this->acquiring ? null : new Field(self::ONLINE, t('shop.setting.online'), Type::Toggle),
            null === $this->spending ? null : new Field(self::BALANCE, t('shop.setting.balance'), Type::Toggle),
            new Field(self::ON_RECEIPT, t('shop.setting.on_receipt'), Type::Toggle),
            new Field(self::PAYMENT_DAYS, t('shop.setting.payment_days')),
            new Field(self::REGISTRATION, t('shop.setting.registration'), Type::Toggle),
        ]));
    }

    public function registered(): bool
    {
        return $this->settings->on(self::REGISTRATION);
    }

    /** @return list<PickupPoint> */
    public function points(): array
    {
        $points = [];
        foreach ($this->sources as $source) {
            array_push($points, ...$source->points());
        }

        return $points;
    }

    /** @return list<Receipt> */
    public function receipts(): array
    {
        return array_values(array_filter([
            $this->settings->on(self::PICKUP) && [] !== $this->points() ? Receipt::Pickup : null,
            $this->settings->on(self::DELIVERY) ? Receipt::Delivery : null,
        ]));
    }

    public function deadline(): \DateTimeImmutable
    {
        return now()->modify(\sprintf('+%d days', max(1, $this->settings->int(self::PAYMENT_DAYS, self::DEFAULT_PAYMENT_DAYS))));
    }

    public function deliveryPrice(): ?string
    {
        $price = Money::parse($this->settings->get(self::DELIVERY_PRICE));

        return null !== $price && Money::isPositive($price) ? $price : null;
    }
}
