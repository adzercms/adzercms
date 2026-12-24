<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Balance\Advances;
use AdzerCMS\Balance\BalanceEvent;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Balance\Spending;
use AdzerCMS\Balance\Subject;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Sum;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderEntry;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\Sale\ShownPrices;
use AdzerCMS\Shop\ShopSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class OrderBalance
{
    public function __construct(
        private TranslatorInterface $translator,
        private Settings $settings,
        private OrderReceipts $receipts,
        private Notifier $notifier,
        private ShownPrices $prices,
        private ?Spending $spending = null,
        private ?Advances $advances = null,
        private ?Ledger $ledger = null,
        private ?LedgerEntryRepository $entries = null,
    ) {
    }

    public function offered(): bool
    {
        return null !== $this->spending && $this->settings->on(ShopSettings::BALANCE);
    }

    public function available(User $buyer): string
    {
        return $this->spending?->available($buyer, $this->prices->currency()) ?? '0';
    }

    public function left(User $buyer): Sum
    {
        return Money::precise($this->available($buyer), $this->prices->currency());
    }

    public function shortage(User $buyer, string $sum): ?Refusal
    {
        return $this->offered() ? $this->spending?->shortage($buyer, $sum, $this->prices->currency()) : self::off();
    }

    /**
     * @param \Closure(): void $write
     * @param \Closure(): void $spent
     */
    public function spend(Order $order, User $buyer, string $sum, \Closure $write, \Closure $spent): ?Refusal
    {
        return null === $this->spending ? self::off() : $this->spending->spend($buyer, OrderEntry::Purchase, $sum, function () use ($order, $sum, $write): Subject {
            $order->takeFromBalance($sum);
            $write();

            return new Subject((int) $order->getId(), $this->translator->trans('shop.order.title', ['number' => $order->getId()]));
        }, $spent, $order->getCurrency());
    }

    /** @param \Closure(): bool $write */
    public function refund(Order $order, \Closure $write): ?Refusal
    {
        $buyer = $order->getBuyer();
        if (null === $this->spending || null === $buyer) {
            return self::off();
        }
        $this->spending->refund($buyer, OrderEntry::Purchase, $order->getFromBalance(), fn (): ?Subject => $write()
            ? new Subject((int) $order->getId(), $this->translator->trans('shop.ledger.refund', ['number' => $order->getId()]))
            : null, $order->getCurrency());

        return null;
    }

    public function handOver(Order $order): ?Refusal
    {
        $buyer = $order->getBuyer();

        return null === $buyer
            ? null
            : $this->advances?->handOver($buyer, OrderEntry::Purchase, (int) $order->getId(), $this->receipts->covered($order), $order->getPhone(), $order->getEmail());
    }

    // ACMS-SHOP-0301
    public function credit(Order $order, Payment $payment): bool
    {
        $buyer = $order->getBuyer();
        if (null === $this->ledger || null === $buyer) {
            return false;
        }
        $paid = Money::portion($order->getDue(), $payment->getAmount(), PaymentService::sum($payment->getItems()));
        $this->ledger->credit($buyer, $paid, $this->translator->trans('shop.ledger.late', ['number' => $order->getId()]), $payment, $order->getCurrency());

        return true;
    }

    public function announce(Payment $payment): void
    {
        $entry = $this->entries?->findOneBy(['payment' => $payment]);
        if (null !== $entry) {
            $this->notifier->notify($entry->getUser(), BalanceEvent::PaymentReceived, ['amount' => $entry->getAmount(), 'currency' => $entry->getCurrency()]);
        }
    }

    private static function off(): Refusal
    {
        return new Refusal(t('shop.refusal.balance_off'));
    }
}
