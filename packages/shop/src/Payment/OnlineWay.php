<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentConfirmed;
use AdzerCMS\Payments\PaymentConfirming;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Shop\Controller\CheckoutController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderPayment;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 30)]
final readonly class OnlineWay implements PaidFromPage, ClosedByReceipt
{
    public const KEY = 'online';

    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Settings $settings,
        private OrderReceipts $receipts,
        private Settlement $settlement,
        private Orders $orders,
        private ?PaymentService $acquiring = null,
        private ?Closings $closings = null,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('shop.payment.online');
    }

    public function prepaid(): bool
    {
        return true;
    }

    public function choices(Purchase $purchase): array
    {
        $methods = $this->settings->on(ShopSettings::ONLINE) ? $this->acquiring?->methods() ?? [] : [];

        return array_map(static fn (string $method, TranslatableInterface $label): PaymentChoice => new PaymentChoice($label, $method), array_keys($methods), array_values($methods));
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        $floor = $this->acquiring?->floor() ?? '0';
        if (Money::compare($purchase->total, $floor) < 0) {
            return Pledge::refused(new Refusal(t('shop.refusal.floor', ['floor' => Money::precise($floor)])));
        }

        return Pledge::of(function (Order $order, \Closure $write) use ($option): null {
            $this->em->wrapInTransaction(function () use ($order, $write, $option): void {
                $write();
                $this->bill($order, (string) $option);
            });

            return null;
        });
    }

    public function ready(): bool
    {
        return true === $this->acquiring?->ready();
    }

    public function offer(Order $order): string|Refusal
    {
        if (null === $this->acquiring || !$this->ready()) {
            return new Refusal(t('shop.refusal.online'));
        }

        $payment = $this->payment($order);
        if (PaymentStatus::Pending !== $payment?->getStatus()) {
            $methods = $this->acquiring->methods();
            $payment = $this->bill($order, null !== $payment && isset($methods[$payment->getMethod()]) ? $payment->getMethod() : (string) array_key_first($methods));
            if ($payment instanceof Refusal) {
                return $payment;
            }
        }

        return $this->urls->generate('payment_code', ['number' => $payment->getNumber()]);
    }

    public function cancel(Order $order, \Closure $write): Cancellation
    {
        return $this->em->wrapInTransaction(function () use ($order, $write): Cancellation {
            $payments = $this->payments($order, true);
            $paid = array_filter($payments, self::confirmed(...));
            $returned = [] !== $paid && array_all($paid, fn (Payment $payment): bool => true === $this->acquiring?->refundable($payment));
            if (!$write($returned)) {
                return new Cancellation();
            }
            foreach ($payments as $payment) {
                $this->acquiring?->cancel($payment);
                if ($returned) {
                    $this->acquiring?->refund($payment);
                }
            }
            $this->reopen($order);
            $money = ['number' => $order->getId(), 'sum' => Money::precise($order->getTotal())];

            return match (true) {
                $returned => new Cancellation(t('shop.flash.refunding', $money)),
                [] !== $paid => new Cancellation(reminder: t('shop.flash.return_money', $money)),
                default => new Cancellation(),
            };
        });
    }

    public function handOver(Order $order): ?Refusal
    {
        $payment = $this->payment($order);
        $items = array_values(array_filter($this->receipts->items($order), static fn (array $item): bool => !isset($item['settled'])));

        return true === $payment?->isAdvance() && [] !== $items
            ? $this->closings?->record($payment, OrderReceipts::SERIES, (string) $order->getId(), $items, $order->getPhone(), $order->getEmail())
            : null;
    }

    public function reopen(Order $order): void
    {
        $this->receipts->reopen($order, false);
    }

    #[AsEventListener]
    public function settle(PaymentConfirming $confirming): void
    {
        $payment = $confirming->payment;
        $order = $this->billed($payment);
        if (null === $order || null === $this->acquiring) {
            return;
        }
        foreach ($this->payments($order) as $other) {
            if ($other !== $payment) {
                $this->acquiring->cancel($other);
            }
        }
        if (!$this->settlement->pay($order, !$this->acquiring->refundable($payment)) && $this->acquiring->refund($payment)) {
            $this->settlement->refund($order);
        }
    }

    #[AsEventListener]
    public function announce(PaymentConfirmed $confirmed): void
    {
        $order = $this->billed($confirmed->payment);
        if (null !== $order) {
            $this->orders->announce($order);
        }
    }

    #[AsEventListener]
    public function unsettle(PaymentRevoking $revoking): void
    {
        $payment = $revoking->payment;
        $order = $this->billed($payment);
        if (null !== $order && !array_any($this->payments($order), static fn (Payment $other): bool => $other !== $payment && self::confirmed($other))) {
            $this->settlement->revoke($order);
        }
    }

    private function bill(Order $order, string $method): Payment|Refusal
    {
        if (null === $this->acquiring) {
            return new Refusal(t('shop.refusal.online'));
        }

        $payment = $this->acquiring->order(
            $this->receipts->items($order),
            $method,
            $this->translator->trans('shop.order.title', ['number' => $order->getId()]),
            $order->getPhone(),
            $order->getEmail(),
            $this->urls->generate(CheckoutController::ORDER, ['key' => $order->getKey()], UrlGeneratorInterface::ABSOLUTE_URL),
        );
        if ($payment instanceof Payment) {
            $order->bill((int) $payment->getId());
            $this->em->flush();
        }

        return $payment;
    }

    private function payment(Order $order): ?Payment
    {
        $payments = $this->payments($order);

        return array_find($payments, self::confirmed(...)) ?? $payments[0] ?? null;
    }

    /** @return list<Payment> */
    private function payments(Order $order, bool $locked = false): array
    {
        $known = $order->getPaymentIds();
        if ([] === $known) {
            return [];
        }

        $query = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Payment::class, 'p')
            ->where('p.id IN (:known)')
            ->setParameter('known', $known)
            ->orderBy('p.id', \SortDirection::Descending)
            ->getQuery();
        if ($locked) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getResult();
    }

    private function billed(Payment $payment): ?Order
    {
        return $this->em->find(OrderPayment::class, $payment->getId())?->getOrder();
    }

    private static function confirmed(Payment $payment): bool
    {
        return PaymentStatus::Confirmed === $payment->getStatus();
    }
}
