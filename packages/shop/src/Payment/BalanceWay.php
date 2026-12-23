<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Balance\Advances;
use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Spending;
use AdzerCMS\Balance\Subject;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderEntry;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 10)]
final readonly class BalanceWay implements ClosedByReceipt
{
    public const KEY = 'balance';

    public function __construct(
        private TranslatorInterface $translator,
        private Settings $settings,
        private OrderReceipts $receipts,
        private Settlement $settlement,
        private ?Spending $spending = null,
        private ?Advances $advances = null,
    ) {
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
        if (null === $this->spending || !$this->settings->on(ShopSettings::BALANCE)) {
            return [];
        }
        if (null === $purchase->buyer) {
            return new Refusal(t('shop.refusal.balance'), BalanceController::PAGE);
        }

        return $this->spending->shortage($purchase->buyer, $purchase->total)
            ?? [new PaymentChoice(t('shop.payment.balance_left', ['sum' => Money::precise($this->spending->available($purchase->buyer))]))];
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        $spending = $this->spending;
        $buyer = $purchase->buyer;
        if (null === $spending || null === $buyer) {
            return Pledge::refused(new Refusal(t('shop.refusal.balance_off')));
        }
        $short = $spending->shortage($buyer, $purchase->total);

        return null === $short
            ? Pledge::of(fn (Order $order, \Closure $write): ?Refusal => $this->spend($spending, $buyer, $order, $write))
            : Pledge::refused($short);
    }

    public function cancel(Order $order, \Closure $write): Cancellation|Refusal
    {
        if (!$order->isPaid()) {
            $write();

            return new Cancellation();
        }
        $buyer = $order->getBuyer();
        if (null === $this->spending || null === $buyer) {
            return new Refusal(t('shop.refusal.balance_off'));
        }

        $this->spending->refund($buyer, OrderEntry::Purchase, $order->getTotal(), function () use ($order, $write): ?Subject {
            if (!$write(true)) {
                return null;
            }
            $this->receipts->reopen($order, true);

            return new Subject((int) $order->getId(), $this->translator->trans('shop.ledger.refund', ['number' => $order->getId()]));
        });

        return new Cancellation(
            t('shop.flash.refunded', ['number' => $order->getId(), 'sum' => Money::precise($order->getTotal())]),
            $this->receipts->returned($order) ? t('shop.flash.return_receipt', ['number' => $order->getId()]) : null,
        );
    }

    public function handOver(Order $order): ?Refusal
    {
        $buyer = $order->getBuyer();

        return null === $buyer
            ? null
            : $this->advances?->handOver($buyer, OrderEntry::Purchase, (int) $order->getId(), $this->receipts->items($order), $order->getPhone(), $order->getEmail());
    }

    public function reopen(Order $order): void
    {
        $this->receipts->reopen($order, false);
    }

    /** @param \Closure(): void $write */
    private function spend(Spending $spending, User $buyer, Order $order, \Closure $write): ?Refusal
    {
        return $spending->spend($buyer, OrderEntry::Purchase, $order->getTotal(), function () use ($order, $write): Subject {
            $write();

            return new Subject((int) $order->getId(), $this->translator->trans('shop.order.title', ['number' => $order->getId()]));
        }, function () use ($order): void {
            $this->settlement->pay($order);
        });
    }
}
