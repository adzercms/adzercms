<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\Settlement;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 10)]
final readonly class BalanceWay implements ClosedByReceipt
{
    public const KEY = 'balance';

    public function __construct(private OrderBalance $balance, private OrderReceipts $receipts, private Settlement $settlement)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('shop.payment.balance');
    }

    public function prepaid(): bool
    {
        return true;
    }

    public function choices(Purchase $purchase): array|Refusal
    {
        if (!$this->balance->offered()) {
            return [];
        }
        if (null === $purchase->buyer) {
            return new Refusal(t('shop.refusal.balance'), BalanceController::PAGE);
        }

        return $this->balance->shortage($purchase->buyer, $purchase->total)
            ?? [new PaymentChoice(t('shop.payment.balance_left', ['sum' => Money::precise($this->balance->available($purchase->buyer))]))];
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        $buyer = $purchase->buyer;
        if (null === $buyer) {
            return Pledge::refused(new Refusal(t('shop.refusal.balance'), BalanceController::PAGE));
        }
        $short = $this->balance->shortage($buyer, $purchase->total);

        return null === $short
            ? Pledge::of(fn (Order $order, \Closure $write): ?Refusal => $this->balance->spend($order, $buyer, $order->getTotal(), $write, function () use ($order): void {
                $this->settlement->pay($order);
            }))
            : Pledge::refused($short);
    }

    public function cancel(Order $order, \Closure $write): Cancellation|Refusal
    {
        if (!$order->isPaid()) {
            $write();

            return new Cancellation();
        }
        if (null === $order->getBuyer()) {
            $write();

            return new Cancellation(reminder: t('shop.flash.return_money', ['number' => $order->getId(), 'sum' => Money::precise($order->getTotal(), $order->getCurrency())]));
        }
        $refusal = $this->balance->refund($order, function () use ($order, $write): bool {
            $written = $write(true);
            if ($written) {
                $this->receipts->reopen($order, true);
            }

            return $written;
        });

        return $refusal ?? new Cancellation(
            t('shop.flash.refunded', ['number' => $order->getId(), 'sum' => Money::precise($order->getFromBalance(), $order->getCurrency())]),
            $this->receipts->returned($order) ? t('shop.flash.return_receipt', ['number' => $order->getId()]) : null,
        );
    }

    public function handOver(Order $order): ?Refusal
    {
        return $this->balance->handOver($order);
    }

    public function reopen(Order $order): void
    {
        $this->receipts->reopen($order, false);
    }
}
