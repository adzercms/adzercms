<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class PaymentWays
{
    /** @param iterable<PaymentWay> $ways */
    public function __construct(
        #[AutowireIterator(PaymentWay::class)]
        private iterable $ways,
    ) {
    }

    public function offer(Purchase $purchase): PaymentOffers
    {
        $payments = [];
        $refusals = [];
        foreach ($this->ways as $way) {
            $choices = $way->choices($purchase);
            if (\is_array($choices) && [] !== $choices && !$way->prepaid() && $purchase->handsOver()) {
                $choices = new Refusal(t('shop.refusal.prepaid'));
            }
            if ($choices instanceof Refusal) {
                $refusals[] = $choices;
            } else {
                array_push($payments, ...array_map(static fn (PaymentChoice $choice): OfferedPayment => new OfferedPayment($way, $choice), $choices));
            }
        }

        return new PaymentOffers($payments, $refusals);
    }

    public function of(Order $order): ?PaymentWay
    {
        return $this->keyed($order->getPayment());
    }

    #[AsTwigFunction('order_payment')]
    public function label(Order $order): TranslatableInterface
    {
        return $this->title($order->getPayment());
    }

    public function title(string $payment): TranslatableInterface
    {
        return $this->keyed($payment)?->label() ?? new StaticMessage($payment);
    }

    private function keyed(string $payment): ?PaymentWay
    {
        foreach ($this->ways as $way) {
            if ($payment === $way->key()) {
                return $way;
            }
        }

        return null;
    }

    public function handOver(Order $order): ?Refusal
    {
        $way = $order->isPaid() ? $this->of($order) : null;

        return $way instanceof ClosedByReceipt ? $way->handOver($order) : null;
    }

    public function reopen(Order $order): void
    {
        $way = $this->of($order);
        if ($way instanceof ClosedByReceipt) {
            $way->reopen($order);
        }
    }
}
