<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Shop\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;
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

    public function __construct(
        private Cart $cart,
        private ShopSettings $settings,
        private EntityManagerInterface $em,
        private PublicForm $form,
        private OrderPayments $paying,
        private Orders $orders,
        private OrderBalance $funds,
    ) {
    }

    /** @param list<CartLine> $lines */
    public function closed(?User $user, array $lines): ?Refusal
    {
        return match (true) {
            [] === $this->settings->receipts() => new Refusal(t('shop.refusal.no_receipt')),
            [] === $this->payments($user, $lines) => $this->funds->closed() ?? new Refusal(t('shop.refusal.no_payment')),
            default => null,
        };
    }

    /**
     * @param list<CartLine> $lines
     *
     * @return list<PaymentChoice>
     */
    public function payments(?User $user, array $lines): array
    {
        $delivery = \in_array(Receipt::Pickup, $this->settings->receipts(), true) ? null : $this->settings->deliveryPrice();

        return array_values(array_filter([...$this->settings->payments(), $this->funds->choice($user, Money::add(Cart::total($lines), $delivery ?? '0'))]));
    }

    /** @return Order|array<string, Refusal>|null */
    public function take(Request $request, ?User $user): Order|array|null
    {
        $input = $request->request;
        if (PublicForm::trapped($input)) {
            return null;
        }

        $lines = $this->cart->lines();
        $closed = [] === $lines ? new Refusal(t('shop.refusal.empty')) : $this->closed($user, $lines);
        if (null !== $closed) {
            return [self::FORM => $closed];
        }

        $receipt = self::chosen($this->settings->receipts(), $input->getString(self::RECEIPT), static fn (Receipt $receipt): string => $receipt->value);
        $payment = self::chosen($this->payments($user, $lines), $input->getString(self::PAYMENT), static fn (PaymentChoice $choice): string => $choice->value());
        $payer = PaymentMethod::Balance === $payment?->method ? $user : null;
        $point = self::chosen($this->settings->points(), $input->getString(self::POINT), static fn (PickupPoint $point): string => $point->key);
        $price = Receipt::Delivery === $receipt ? $this->settings->deliveryPrice() : null;
        $total = Money::add(Cart::total($lines), $price ?? '0');
        $name = trim($input->getString(self::NAME));
        $phone = ContactKind::Phone->normalize(trim($input->getString(self::PHONE)));
        $email = trim($input->getString(self::EMAIL));
        $delivery = trim($input->getString(self::ADDRESS));
        $comment = trim($input->getString(self::COMMENT));

        $refusals = array_filter([
            self::NAME => '' === $name || mb_strlen($name) > Order::NAME ? new Refusal(t('shop.refusal.buyer', ['limit' => Order::NAME])) : null,
            self::PHONE => null === $phone ? new Refusal(t('shop.refusal.phone')) : null,
            self::EMAIL => '' === $email || null !== ContactKind::Email->normalize($email) ? null : new Refusal(t('shop.refusal.email')),
            self::RECEIPT => null === $receipt ? new Refusal(t('shop.refusal.receipt')) : null,
            self::POINT => Receipt::Pickup === $receipt && null === $point ? new Refusal(t('shop.refusal.point')) : null,
            self::ADDRESS => Receipt::Delivery === $receipt && ('' === $delivery || mb_strlen($delivery) > Order::ADDRESS) ? new Refusal(t('shop.refusal.address', ['limit' => Order::ADDRESS])) : null,
            self::PAYMENT => match (true) {
                null === $payment => new Refusal(t('shop.refusal.payment')),
                null !== $payment->online => $this->paying->below($total),
                null !== $payer => $this->funds->shortage($payer, $total),
                default => null,
            },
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
            $payment->method,
            $price,
            $total,
            $payer,
        );
        foreach ($lines as $line) {
            $order->hold($line->product, $line->product->getName(), $line->variant?->getName(), $line->price(), $line->quantity);
        }
        if (null === $payer) {
            $this->em->persist($order);
            $this->em->flush();
        } else {
            $refusal = $this->funds->pay($order, $payer);
            if (null !== $refusal) {
                return [self::PAYMENT => $refusal];
            }
        }
        $this->cart->clear();
        if (null === $payment->online) {
            $this->orders->announce($order);
        } else {
            $this->paying->open($order, $payment->online);
        }

        return $order;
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
