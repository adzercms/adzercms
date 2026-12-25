<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Payment\Cancellation;
use AdzerCMS\Shop\Payment\PaymentWays;
use AdzerCMS\Shop\Payment\Pledge;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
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

    public function receive(Order $order): void
    {
        $this->em->wrapInTransaction(function () use ($order): void {
            $this->em->persist($order);
            $this->em->flush();
            $this->events->dispatch(new OrderTaken($order, true));
            $this->pay($order);
        });
    }

    // ACMS-SHOP-0308
    /** @param array<string, Returned> $returned */
    public function follow(Order $order, OrderStatus $status, array $returned): void
    {
        $this->em->wrapInTransaction(function () use ($order, $status, $returned): void {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $this->em->createQuery(\sprintf('SELECT i FROM %s i WHERE i.order = :order', OrderItem::class))
                ->setParameter('order', $order)
                ->setHint(Query::HINT_REFRESH, true)
                ->getResult();
            $quantities = $order->giveBack($returned);
            if ([] !== $quantities) {
                $this->events->dispatch(new ItemsReturned($order, $quantities));
            }
            if (\in_array($order->getStatus(), [OrderStatus::Cancelled, $status], true)) {
                return;
            }
            if (OrderStatus::Cancelled === $status) {
                $this->close($order, true, restocked: false);
            } else {
                $this->stage($order, $status);
            }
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
        return $this->withdraw($order, static fn (): bool => OrderStatus::AwaitingPayment === $order->getStatus(), true) instanceof Cancellation;
    }

    /** @param \Closure(): bool $open */
    private function withdraw(Order $order, \Closure $open, bool $unpaid = false): Cancellation|Refusal|null
    {
        $written = false;
        $write = function (bool $returned = false) use ($order, $open, $unpaid, &$written): bool {
            return $written = $this->em->wrapInTransaction(function () use ($order, $open, $unpaid, $returned): bool {
                $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
                if (!$open()) {
                    return false;
                }
                $this->close($order, $returned, $unpaid);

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

    private function close(Order $order, bool $returned, bool $unpaid = false, bool $restocked = true): void
    {
        $repeated = OrderStatus::Cancelled === $order->getStatus();
        $sold = $order->isSold();
        $order->cancel($returned, $unpaid);
        if (!$repeated) {
            $this->events->dispatch(new OrderCancelled($order, $restocked));
        }
        $this->tell($order, $sold);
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
