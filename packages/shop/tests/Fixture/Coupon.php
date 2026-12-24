<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Sale\DiscountOffer;
use AdzerCMS\Shop\Sale\OrderDiscount;
use Symfony\Component\Translation\StaticMessage;

final class Coupon implements OrderDiscount
{
    public const SENIOR = 'shop.coupon.senior';
    public const JUNIOR = 'shop.coupon.junior';
    public const KEY = 'coupon';
    public const CODE = 'SPRING';
    public const UNKNOWN = 'Unknown coupon';
    public const TITLE = 'By coupon';

    public ?int $percent = null;
    public ?Refusal $late = null;

    /** @var list<string> */
    public array $taken = [];

    public function offer(Purchase $purchase): ?DiscountOffer
    {
        if (null === $this->percent) {
            return null;
        }

        $code = $purchase->input(self::KEY)['code'] ?? '';
        $known = self::CODE === $code;
        $prices = [];
        foreach ($known ? $purchase->lines : [] as $line) {
            $prices[$line->offer->key()] = Money::percent($line->offer->price(), (string) (100 - $this->percent));
        }

        return new DiscountOffer(
            new StaticMessage(self::TITLE),
            '@Theme/_filter_field.html.twig',
            ['filter' => Filter::text(self::KEY.'[code]', new StaticMessage('Coupon')), 'value' => $code],
            $prices,
            $known || '' === $code ? null : new Refusal(new StaticMessage(self::UNKNOWN)),
            $known ? function (Order $order): void {
                if (null !== $this->late) {
                    throw new OrderRefused($this->late);
                }
                $this->taken[] = $order->getTotal();
            } : null,
        );
    }
}
