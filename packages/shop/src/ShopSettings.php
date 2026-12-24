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
use AdzerCMS\Shop\Sale\Exchange;
use AdzerCMS\Shop\Sale\ShownPrices;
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
        private ShownPrices $prices,
        private Exchange $exchange,
        private ?PaymentService $acquiring = null,
        private ?Spending $spending = null,
    ) {
    }

    public function settingFields(): array
    {
        return array_values(array_filter([
            new Field(self::PICKUP, t('shop.setting.pickup'), Type::Toggle, zoned: true),
            OwnPoints::field(),
            new Field(self::DELIVERY, t('shop.setting.delivery'), Type::Toggle, zoned: true),
            new Field(self::DELIVERY_PRICE, t('shop.setting.delivery_price'), Type::Decimal, zoned: true, inherited: fn (string $price): string => '' === $price ? '' : Money::plain((string) $this->exchanged($price))),
            null === $this->acquiring ? null : new Field(self::ONLINE, t('shop.setting.online'), Type::Toggle, zoned: true),
            null === $this->spending ? null : new Field(self::BALANCE, t('shop.setting.balance'), Type::Toggle, zoned: true),
            new Field(self::ON_RECEIPT, t('shop.setting.on_receipt'), Type::Toggle, zoned: true),
            new Field(self::PAYMENT_DAYS, t('shop.setting.payment_days'), zoned: true),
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
            $this->settings->on(self::DELIVERY) && null !== $this->delivery() ? Receipt::Delivery : null,
        ]));
    }

    public function deadline(): \DateTimeImmutable
    {
        return now()->modify(\sprintf('+%d days', max(1, $this->settings->int(self::PAYMENT_DAYS, self::DEFAULT_PAYMENT_DAYS))));
    }

    public function deliveryPrice(): ?string
    {
        $price = $this->delivery();

        return null !== $price && Money::isPositive($price) ? $price : null;
    }

    private function delivery(): ?string
    {
        $price = Money::parse($this->settings->get(self::DELIVERY_PRICE)) ?? '0';

        return $this->settings->inherited(self::DELIVERY_PRICE) ? $this->exchanged($price) : $price;
    }

    private function exchanged(string $rubles): ?string
    {
        return $this->exchange->into($this->prices->currency(), $rubles);
    }
}
