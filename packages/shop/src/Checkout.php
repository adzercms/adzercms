<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Payment\OfferedPayment;
use AdzerCMS\Shop\Payment\PaymentOffers;
use AdzerCMS\Shop\Payment\PaymentWays;
use AdzerCMS\Shop\Payment\Pledge;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Sale\DiscountedPurchase;
use AdzerCMS\Shop\Sale\OrderDiscounts;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class Checkout
{
    public const NAME = 'name';
    public const PHONE = 'phone';
    public const EMAIL = 'email';
    public const RECEIPT = 'receipt';
    public const POINT = 'point';
    public const ADDRESS = 'address';
    public const PAYMENT = 'payment';
    public const COMMENT = 'comment';
    public const FORM = 'form';
    public const FIELDS = 'fields';
    public const KEY = 'key';
    public const TOTAL = 'total';
    public const RECOUNT = 'recount';

    public function __construct(
        private ShopSettings $settings,
        private PublicForm $form,
        private Orders $orders,
        private OrderDiscounts $discounts,
        private PaymentWays $ways,
        private Settlement $settlement,
        private ManagerRegistry $managers,
        private AdvertisingConsent $advertising,
    ) {
    }

    public function placed(Request $request): ?Order
    {
        $key = self::key($request->request);

        return null === $key ? null : $this->managers->getRepository(Order::class)->findOneBy(['key' => $key]);
    }

    /**
     * @param list<CartLine>                                $lines
     * @param InputBag<bool|float|int|string>|null          $input
     * @param array<string, Refusal|array<string, Refusal>> $refusals
     *
     * @return array<string, mixed>
     */
    public function form(array $lines, ?User $user, ?InputBag $input = null, array $refusals = []): array
    {
        $receipts = $this->receipts($lines);
        $receipt = self::chosen($receipts, $input?->getString(self::RECEIPT) ?? '', static fn (Receipt $receipt): string => $receipt->value);
        $discounted = $this->discounts->apply($this->purchase($user, $lines, $input, $receipt));
        $offers = $this->ways->offer($discounted->purchase);
        $delivery = \count($receipts) > 1 ? $this->settings->deliveryPrice() : null;

        return [
            'lines' => $lines,
            'totals' => self::totals($lines, $discounted, $this->delivery($lines, $receipt)),
            'closed' => $this->closed($lines, $offers),
            'recounted' => [] !== $discounted->offers || (null !== $delivery && Receipt::Delivery === $receipt),
            'delivery' => $delivery,
            'discounts' => $discounted->offers,
            'receipts' => $receipts,
            'payments' => $offers->payments,
            'unavailable' => $offers->refusals,
            'mailed' => $discounted->purchase->handsOver(),
            'points' => $this->settings->points(),
            'input' => $input?->all() ?? self::known($user),
            'key' => (null === $input ? null : self::key($input)) ?? Order::newKey(),
            'total' => Cart::total($lines),
            'refusals' => $refusals,
        ];
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return Order|array<string, Refusal|array<string, Refusal>>|null
     */
    public function take(Request $request, ?User $user, array $lines): Order|array|null
    {
        if (PublicForm::trapped($request->request)) {
            return null;
        }
        if (self::recounts($request)) {
            return array_filter([self::FORM => $this->discounts->apply($this->purchase($user, $lines, $request->request))->refusal()]);
        }
        $taken = $this->accept($request, $user, $lines);

        return $taken instanceof Order ? $taken : $this->placed($request) ?? $taken;
    }

    public static function recounts(Request $request): bool
    {
        return $request->request->getBoolean(self::RECOUNT);
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return Order|array<string, Refusal|array<string, Refusal>>
     */
    private function accept(Request $request, ?User $user, array $lines): Order|array
    {
        $input = $request->request;
        $discounted = $this->discounts->apply($this->purchase($user, $lines, $input));
        $sold = $discounted->purchase->lines;
        $offers = $this->ways->offer($discounted->purchase);
        $closed = [] === $lines ? [new Refusal(t('shop.refusal.empty'))] : $this->closed($lines, $offers);
        if ([] !== $closed) {
            return [self::FORM => $closed[0]];
        }

        $receipt = self::chosen($this->receipts($lines), $input->getString(self::RECEIPT), static fn (Receipt $receipt): string => $receipt->value);
        $payment = self::chosen($offers->payments, $input->getString(self::PAYMENT), static fn (OfferedPayment $payment): string => $payment->value());
        $point = self::chosen($this->settings->points(), $input->getString(self::POINT), static fn (PickupPoint $point): string => $point->key);
        $price = Receipt::Delivery === $receipt ? $this->settings->deliveryPrice() : null;
        $goods = Cart::total($lines);
        $shown = Money::parse($input->getString(self::TOTAL));
        $total = Money::add(Cart::total($sold), $price ?? '0');
        $name = trim($input->getString(self::NAME));
        $phone = ContactKind::Phone->typed($input->getString(self::PHONE));
        $email = trim($input->getString(self::EMAIL));
        $delivery = trim($input->getString(self::ADDRESS));
        $comment = trim($input->getString(self::COMMENT));
        $purchase = new Purchase($user, $sold, $total, $input);
        $pledge = null === $payment ? Pledge::refused(new Refusal(t('shop.refusal.payment'))) : $payment->way->pledge($purchase, $payment->choice->option);

        $refusals = array_filter([
            self::FORM => null !== $shown && 1 === Money::compare($goods, $shown) ? new Refusal(t('shop.refusal.total', ['total' => Money::precise($goods)])) : $discounted->refusal(),
            self::NAME => '' === $name || mb_strlen($name) > Order::NAME ? new Refusal(t('shop.refusal.buyer', ['limit' => Order::NAME])) : null,
            self::PHONE => null === $phone ? new Refusal(t('shop.refusal.phone')) : null,
            self::EMAIL => match (true) {
                '' === $email => $purchase->handsOver() ? new Refusal(t('shop.refusal.email_needed')) : null,
                null === ContactKind::Email->normalize($email) => new Refusal(t('shop.refusal.email')),
                default => null,
            },
            self::RECEIPT => null === $receipt ? new Refusal(t('shop.refusal.receipt')) : null,
            self::POINT => Receipt::Pickup === $receipt && null === $point ? new Refusal(t('shop.refusal.point')) : null,
            self::ADDRESS => Receipt::Delivery === $receipt && ('' === $delivery || mb_strlen($delivery) > Order::ADDRESS) ? new Refusal(t('shop.refusal.address', ['limit' => Order::ADDRESS])) : null,
            self::PAYMENT => $pledge->refusal,
            self::FIELDS => $pledge->refusals,
            self::COMMENT => mb_strlen($comment) > Order::COMMENT ? new Refusal(t('shop.refusal.comment', ['limit' => Order::COMMENT])) : null,
        ]);
        if ([] !== $refusals || null === $receipt || null === $payment || null === $phone) {
            return $refusals;
        }
        $refusal = $this->form->refusal($request, self::class);
        if (null !== $refusal) {
            return [self::FORM => $refusal];
        }

        $pickup = Receipt::Pickup === $receipt ? $point : null;
        $order = new Order(
            $name,
            $phone,
            ContactKind::Email->normalize($email),
            $receipt,
            $pickup?->key,
            $pickup?->address,
            Receipt::Delivery === $receipt ? $delivery : null,
            '' === $comment ? null : $comment,
            $payment->way->key(),
            $price,
            $total,
            $user,
            $payment->way->prepaid(),
            self::key($input),
        );
        foreach ($sold as $line) {
            $offer = $line->offer;
            $order->hold($offer->product, $offer->product->getName(), $offer->variant?->getName(), $offer->price(), $line->quantity, $offer->variant, $offer->terms->delivered, $offer->terms->subject);
        }
        try {
            $refusal = $this->settlement->take($order, $pledge, $discounted->settle(...));
        } catch (OrderRefused $refused) {
            $this->managers->resetManager();

            return [self::FORM => $refused->refusal];
        } catch (UniqueConstraintViolationException $repeated) {
            $this->managers->resetManager();

            return $this->placed($request) ?? throw $repeated;
        }
        if (null !== $refusal) {
            return [self::PAYMENT => $refusal];
        }
        $this->orders->announce($order);
        if (null !== $user) {
            $this->advertising->sent($user, $request);
        }

        return $order;
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<Refusal>
     */
    private function closed(array $lines, PaymentOffers $offers): array
    {
        return match (true) {
            array_any($lines, static fn (CartLine $line): bool => null !== $line->offer->terms->refusal) => [new Refusal(t('shop.refusal.unsold'))],
            [] === $this->receipts($lines) => [new Refusal(t('shop.refusal.no_receipt'))],
            [] !== $offers->payments => [],
            [] !== $offers->refusals => $offers->refusals,
            default => [new Refusal(t('shop.refusal.no_payment'))],
        };
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<Receipt>
     */
    private function receipts(array $lines): array
    {
        return array_any($lines, static fn (CartLine $line): bool => $line->offer->terms->delivered) ? $this->settings->receipts() : [Receipt::None];
    }

    /** @param list<CartLine> $lines */
    private function delivery(array $lines, ?Receipt $receipt): ?string
    {
        return Receipt::Delivery === ($receipt ?? $this->receipts($lines)[0] ?? null) ? $this->settings->deliveryPrice() : null;
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<Total>
     */
    private static function totals(array $lines, DiscountedPurchase $discounted, ?string $delivery): array
    {
        $totals = Cart::totals($lines, $discounted->cuts);

        return null === $delivery ? $totals : [
            ...$totals,
            new Total(t('shop.cart.delivery'), $delivery),
            new Total(t('shop.cart.with_delivery'), Money::add($totals[array_key_last($totals)]->sum, $delivery)),
        ];
    }

    /**
     * @param list<CartLine>                       $lines
     * @param InputBag<bool|float|int|string>|null $input
     */
    private function purchase(?User $user, array $lines, ?InputBag $input, ?Receipt $receipt = null): Purchase
    {
        return new Purchase($user, $lines, Money::add(Cart::total($lines), $this->delivery($lines, $receipt) ?? '0'), $input);
    }

    /** @param InputBag<bool|float|int|string> $input */
    private static function key(InputBag $input): ?string
    {
        $key = $input->getString(self::KEY);

        return 1 === preg_match('/^[0-9a-f]{32}$/D', $key) ? $key : null;
    }

    /** @return array<string, string> */
    private static function known(?User $user): array
    {
        return null === $user ? [] : [
            self::NAME => trim($user->getFirstName().' '.$user->getLastName()),
            self::PHONE => ContactKind::Phone->display((string) $user->getPhone()),
            self::EMAIL => (string) $user->getEmail(),
        ];
    }

    /**
     * @template T
     *
     * @param list<T>             $offered
     * @param \Closure(T): string $key
     *
     * @return T|null
     */
    private static function chosen(array $offered, string $asked, \Closure $key): mixed
    {
        return 1 === \count($offered) && '' === $asked ? $offered[0] : array_find($offered, static fn (mixed $choice): bool => $asked === $key($choice));
    }
}
