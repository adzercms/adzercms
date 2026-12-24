<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Payment\Cancellation;
use AdzerCMS\Shop\Payment\PaymentWays;
use AdzerCMS\Shop\Payment\Pledge;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\Translation\t;

final readonly class Settlement
{
    public function __construct(
        private EntityManagerInterface $em,
        private EventDispatcherInterface $events,
        private PaymentWays $ways,
        private ShopSettings $settings,
    ) {
    }

    /** @param (\Closure(Order): void)|null $step */
    public function take(Order $order, Pledge $pledge, ?\Closure $step = null): ?Refusal
    {
        return $pledge->take($order, function () use ($order, $step): void {
            $this->em->wrapInTransaction(function () use ($order, $step): void {
                $this->wait($order);
                $this->em->persist($order);
                $this->em->flush();
                $this->events->dispatch(new OrderTaken($order));
                if (null !== $step) {
                    $step($order);
                }
            });
        });
    }

    public function pay(Order $order, bool $resume = false): bool
    {
        return $this->em->wrapInTransaction(function () use ($order, $resume): bool {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if ($order->isPaid()) {
                return false;
            }
            $cancelled = OrderStatus::Cancelled === $order->getStatus();
            $sold = $order->isSold();
            $order->settle($resume);
            if (OrderStatus::Cancelled === $order->getStatus()) {
                return false;
            }
            if ($cancelled) {
                $this->events->dispatch(new OrderResumed($order, true));
            }
            if (Receipt::None === $order->getReceipt() && null === $this->ways->handOver($order)) {
                $order->stage(OrderStatus::Done);
            }
            $this->events->dispatch(new OrderPaid($order));
            $this->tell($order, $sold);

            return true;
        });
    }

    public function stage(Order $order, OrderStatus $status): void
    {
        $cancelled = OrderStatus::Cancelled === $order->getStatus();
        $sold = $order->isSold();
        $order->stage($status);
        if ($cancelled) {
            $this->events->dispatch(new OrderResumed($order));
        }
        $this->tell($order, $sold);
    }

    public function revoke(Order $order): void
    {
        $this->em->wrapInTransaction(function () use ($order): void {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $sold = $order->isSold();
            $order->unsettle();
            $this->wait($order);
            $this->tell($order, $sold);
        });
    }

    public function refund(Order $order): void
    {
        $this->em->wrapInTransaction(function () use ($order): void {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (OrderStatus::Cancelled === $order->getStatus()) {
                $order->cancel(true);
            }
        });
    }

    public function cancel(Order $order): Cancellation|Refusal
    {
        return $this->withdraw($order, static fn (): bool => !$order->isRefunded()) ?? new Refusal(t('shop.refusal.refunded'));
    }

    public function lapse(Order $order): bool
    {
        return $this->withdraw($order, static fn (): bool => OrderStatus::AwaitingPayment === $order->getStatus()) instanceof Cancellation;
    }

    /** @param \Closure(): bool $open */
    private function withdraw(Order $order, \Closure $open): Cancellation|Refusal|null
    {
        $written = false;
        $write = function (bool $returned = false) use ($order, $open, &$written): bool {
            return $written = $this->em->wrapInTransaction(function () use ($order, $open, $returned): bool {
                $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
                if (!$open()) {
                    return false;
                }
                $repeated = OrderStatus::Cancelled === $order->getStatus();
                $sold = $order->isSold();
                $order->cancel($returned);
                if (!$repeated) {
                    $this->events->dispatch(new OrderCancelled($order));
                }
                $this->tell($order, $sold);

                return true;
            });
        };
        $way = $this->ways->of($order);
        if (null === $way) {
            $write();
            $outcome = new Cancellation();
        } else {
            $outcome = $way->cancel($order, $write);
        }

        return $written || $outcome instanceof Refusal ? $outcome : null;
    }

    private function tell(Order $order, bool $sold): void
    {
        if ($order->isSold() !== $sold) {
            $this->events->dispatch(new SaleChanged($order));
        }
    }

    private function wait(Order $order): void
    {
        if (OrderStatus::AwaitingPayment === $order->getStatus()) {
            $order->waitUntil($this->settings->deadline());
        }
    }
}
