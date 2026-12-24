<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\OwnerPayments;
use AdzerCMS\Payments\PaymentConfirmed;
use AdzerCMS\Payments\PaymentConfirming;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\Withdrawal;
use AdzerCMS\Shop\Controller\CheckoutController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderPayment;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use Doctrine\ORM\EntityManagerInterface;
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
        private ?OwnerPayments $payments = null,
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
        if (null === $this->payments || !$this->ready()) {
            return new Refusal(t('shop.refusal.online'));
        }

        return $this->payments->open($order->getPaymentIds(), fn (string $method): Payment|Refusal => $this->bill($order, $method));
    }

    public function cancel(Order $order, \Closure $write): Cancellation
    {
        $cancel = function (bool $returned = false) use ($order, $write): bool {
            $written = $write($returned);
            if ($written) {
                $this->reopen($order);
            }

            return $written;
        };
        if (null === $this->payments) {
            $cancel();

            return new Cancellation();
        }
        $money = ['number' => $order->getId(), 'sum' => Money::precise($order->getTotal())];

        return match ($this->payments->withdraw($order->getPaymentIds(), $cancel)) {
            Withdrawal::Returned => new Cancellation(t('shop.flash.refunding', $money)),
            Withdrawal::Owed => new Cancellation(reminder: t('shop.flash.return_money', $money)),
            default => new Cancellation(),
        };
    }

    public function handOver(Order $order): ?Refusal
    {
        $payment = $this->payments?->current($order->getPaymentIds());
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
        if (null !== $order && false === $this->payments?->settle($payment, $order->getPaymentIds(), fn (bool $resume): bool => $this->settlement->pay($order, $resume))) {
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
        if (null !== $order && true === $this->payments?->unpaid($order->getPaymentIds(), $payment)) {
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

    private function billed(Payment $payment): ?Order
    {
        return $this->em->find(OrderPayment::class, $payment->getId())?->getOrder();
    }
}
