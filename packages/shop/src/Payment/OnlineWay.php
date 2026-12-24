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
    public const string FROM_BALANCE = 'balance';

    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Settings $settings,
        private OrderReceipts $receipts,
        private Settlement $settlement,
        private Orders $orders,
        private OrderBalance $balance,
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
        $part = [] === $methods ? null : $this->part($purchase);
        $context = null === $part ? [] : [
            'part' => $part,
            'due' => Money::sub($purchase->total, $part),
            'on' => '' !== ($purchase->input(self::KEY)[self::FROM_BALANCE] ?? null),
        ];

        return array_map(static fn (string $method, TranslatableInterface $label): PaymentChoice => new PaymentChoice($label, $method, null === $part ? null : '@Shop/_part.html.twig', $context), array_keys($methods), array_values($methods));
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        $floor = $this->floor();
        if (Money::compare($purchase->total, $floor) < 0) {
            return Pledge::refused(new Refusal(t('shop.refusal.floor', ['floor' => Money::precise($floor)])));
        }
        $asked = $purchase->input(self::KEY)[self::FROM_BALANCE] ?? null;
        $part = \is_string($asked) ? Money::parse($asked) ?? '0' : '0';
        $buyer = $purchase->buyer;
        if (null === $buyer || !Money::isPositive($part)) {
            return Pledge::of(function (Order $order, \Closure $write) use ($option): null {
                $this->em->wrapInTransaction(function () use ($order, $write, $option): void {
                    $write();
                    $this->bill($order, (string) $option);
                });

                return null;
            });
        }
        $due = Money::sub($purchase->total, $part);
        $refusal = Money::isPositive($due) && Money::compare($due, $floor) >= 0 ? $this->balance->shortage($buyer, $part) : new Refusal(t('shop.refusal.part'));

        return null === $refusal
            ? Pledge::of(fn (Order $order, \Closure $write): ?Refusal => $this->balance->spend($order, $buyer, $part, $write, function () use ($order, $option): void {
                $this->bill($order, (string) $option);
            }))
            : Pledge::refused($refusal);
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

    public function cancel(Order $order, \Closure $write): Cancellation|Refusal
    {
        if ($order->isSplit() && null !== $order->getBuyer()) {
            return $this->cancelSplit($order, $write);
        }

        return match ($this->withdraw($order, $write, false)) {
            Withdrawal::Returned => new Cancellation(self::flash('refunding', $order, $order->getDue()), $order->isSplit() ? self::flash('return_money', $order, $order->getFromBalance()) : null),
            Withdrawal::Owed => new Cancellation(reminder: self::flash('return_money', $order, $order->getTotal())),
            default => new Cancellation(),
        };
    }

    public function handOver(Order $order): ?Refusal
    {
        $payment = $this->payments?->current($order->getPaymentIds());
        $items = array_values(array_filter($this->receipts->due($order), static fn (array $item): bool => !isset($item['settled'])));
        $refusal = true === $payment?->isAdvance() && [] !== $items
            ? $this->closings?->record($payment, OrderReceipts::SERIES, (string) $order->getId(), $items, $order->getPhone(), $order->getEmail())
            : null;

        return $refusal ?? ($order->isSplit() ? $this->balance->handOver($order) : null);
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
        if (null !== $order && false === $this->payments?->settle($payment, $order->getPaymentIds(), fn (bool $resume): bool => $this->settlement->pay($order, $resume) || ($resume && $this->credit($order, $payment)))) {
            $this->settlement->refund($order);
        }
    }

    #[AsEventListener]
    public function announce(PaymentConfirmed $confirmed): void
    {
        $order = $this->billed($confirmed->payment);
        if (null !== $order) {
            $this->orders->announce($order);
            if ($order->isSplit()) {
                $this->balance->announce($confirmed->payment);
            }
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

    private function floor(): string
    {
        return $this->acquiring?->floor() ?? '0';
    }

    private function part(Purchase $purchase): ?string
    {
        if (null === $purchase->buyer || !$this->balance->offered()) {
            return null;
        }
        $available = $this->balance->available($purchase->buyer);
        $part = Money::least($available, Money::sub($purchase->total, $this->floor()));

        return Money::isPositive($part) && Money::compare($available, $purchase->total) < 0 ? $part : null;
    }

    /** @param \Closure(bool $returned=): bool $write */
    private function cancelSplit(Order $order, \Closure $write): Cancellation|Refusal
    {
        $outcome = null;
        $refusal = $this->balance->refund($order, function () use ($order, $write, &$outcome): bool {
            $written = false;
            $outcome = $this->withdraw($order, static function () use ($write, &$written): bool {
                return $written = $write(true);
            }, true);

            return $written;
        });

        return $refusal ?? new Cancellation(
            Withdrawal::Returned === $outcome
                ? t('shop.flash.refunding_parts', ['number' => $order->getId(), 'sum' => Money::precise($order->getDue(), $order->getCurrency()), 'part' => Money::precise($order->getFromBalance(), $order->getCurrency())])
                : self::flash('refunded', $order, $order->getFromBalance()),
            match (true) {
                Withdrawal::Owed === $outcome => self::flash('return_money', $order, $order->getDue()),
                $this->receipts->returned($order) => t('shop.flash.return_receipt', ['number' => $order->getId()]),
                default => null,
            },
        );
    }

    private static function flash(string $message, Order $order, string $sum): TranslatableInterface
    {
        return t('shop.flash.'.$message, ['number' => $order->getId(), 'sum' => Money::precise($sum, $order->getCurrency())]);
    }

    /** @param \Closure(bool $returned=): bool $write */
    private function withdraw(Order $order, \Closure $write, bool $returned): ?Withdrawal
    {
        $cancel = function (bool $refunded = false) use ($order, $write, $returned): bool {
            $written = $write($refunded);
            if ($written) {
                $this->receipts->reopen($order, $returned);
            }

            return $written;
        };
        if (null === $this->payments) {
            $cancel();

            return null;
        }

        return $this->payments->withdraw($order->getPaymentIds(), $cancel);
    }

    private function credit(Order $order, Payment $payment): bool
    {
        if (!$order->isSplit() || !$this->balance->credit($order, $payment)) {
            return false;
        }
        $this->settlement->refund($order);

        return true;
    }

    private function bill(Order $order, string $method): Payment|Refusal
    {
        if (null === $this->acquiring) {
            return new Refusal(t('shop.refusal.online'));
        }

        $payment = $this->acquiring->order(
            $this->receipts->due($order),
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
