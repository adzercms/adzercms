<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Labels;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Payment\Cancellation;
use AdzerCMS\Shop\Payment\PaymentWays;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Orders
{
    public const SLICE = 'slice';

    public function __construct(
        private EntityManagerInterface $em,
        private Notifier $notifier,
        private UserRepository $users,
        private Settlement $settlement,
        private PaymentWays $ways,
        private ManagerRegistry $managers,
    ) {
    }

    public function purchased(User $buyer, Product $product): bool
    {
        return [] !== $this->purchases($buyer)
            ->select('1')
            ->andWhere('i.product = :product')
            ->setParameter('product', $product)
            ->setMaxResults(1)
            ->getQuery()->getScalarResult();
    }

    /** @return list<int> */
    public function purchasedProducts(User $buyer): array
    {
        return array_values(array_map(intval(...), $this->purchases($buyer)
            ->select('IDENTITY(i.product) AS product', 'MAX(o.id) AS HIDDEN latest')
            ->andWhere('i.product IS NOT NULL')
            ->groupBy('product')
            ->orderBy('latest', 'DESC')
            ->getQuery()->getSingleColumnResult()));
    }

    public function ordered(Product $product): bool
    {
        return [] !== $this->em->createQueryBuilder()
            ->select('1')
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->where('i.product = :product', 'o.status <> :cancelled')
            ->setParameter('product', $product)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->setMaxResults(1)
            ->getQuery()->getScalarResult();
    }

    private function purchases(User $buyer): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->where('o.buyer = :buyer', 'o.soldAt IS NOT NULL')
            ->setParameter('buyer', $buyer);
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        /** @var list<array{status: OrderStatus, total: int|string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('o.status AS status', 'COUNT(o.id) AS total')
            ->from(Order::class, 'o')
            ->groupBy('o.status')
            ->getQuery()->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['status']->value] = (int) $row['total'];
        }

        return $counts;
    }

    /** @return array{table: Table, rows: list<Order>} */
    public function listing(Request $request, string $route): array
    {
        $statuses = $this->counts();
        $rest = \array_slice(OrderSlice::cases(), 1);
        $counts = ['' => OrderSlice::Fresh->total($statuses)];
        foreach ($rest as $slice) {
            $counts[$slice->value] = $slice->total($statuses);
        }
        $tabs = Filter::tabs(self::SLICE, OrderSlice::Fresh->label(), Labels::of($rest), $counts, alert: '');
        $slice = OrderSlice::tryFrom(Table::values($request, [$tabs])[self::SLICE] ?? '') ?? OrderSlice::Fresh;

        return $this->received($request, $route, [$tabs], [], $this->em->createQueryBuilder()
            ->where('o.status IN (:statuses)')
            ->setParameter('statuses', array_map(static fn (OrderStatus $status): string => $status->value, $slice->statuses())));
    }

    public function countOf(int $buyer): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(o.id)')
            ->from(Order::class, 'o')
            ->where('o.buyer = :buyer')
            ->setParameter('buyer', $buyer)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array{table: Table, rows: list<Order>}
     */
    public function of(int $buyer, Request $request, string $route, array $sticky): array
    {
        return $this->received($request, $route, [], $sticky, $this->em->createQueryBuilder()
            ->where('o.buyer = :buyer')
            ->setParameter('buyer', $buyer), $buyer);
    }

    /**
     * @param list<Filter>         $tabs
     * @param array<string, mixed> $sticky
     *
     * @return array{table: Table, rows: list<Order>}
     */
    private function received(Request $request, string $route, array $tabs, array $sticky, QueryBuilder $builder, ?int $buyer = null): array
    {
        $now = now();
        $period = Period::ledger($request, $now);
        [$payments, $first] = $this->span($buyer);
        $table = Table::of($request, $route, [
            Column::of('number', t('shop.column.number'), 'o.id'),
            Column::of('phone', t('shop.field.phone'), 'o.phone')->aside(),
            Column::of('total', t('shop.cart.total'), 'o.total'),
            Column::of('receipt', t('shop.field.receipt'), 'o.receipt')->aside(),
            Column::of('payment', t('shop.field.payment'), 'o.payment')->aside(),
            Column::of('arrived', t('shop.column.arrived'), 'o.arrived')->aside(),
            Column::of('status', t('core.column.status'), 'o.status'),
        ], 'arrived', false, filters: [
            ...$tabs,
            Filter::select('payment', t('shop.field.payment'), $payments)->on('o.payment'),
            ...$period->filters((int) ($first ?? $now)->format('Y'), $now),
        ], sticky: $sticky);

        $period->narrow($builder->select('o')->from(Order::class, 'o'), 'o.arrived');

        return self::found($table, $builder);
    }

    /** @return array{array<string, TranslatableInterface>, ?\DateTimeImmutable} */
    private function span(?int $buyer): array
    {
        $builder = $this->em->createQueryBuilder()
            ->select('o.payment AS payment', 'MIN(o.arrived) AS since')
            ->from(Order::class, 'o')
            ->groupBy('o.payment')
            ->orderBy('o.payment', \SortDirection::Ascending);
        if (null !== $buyer) {
            $builder->where('o.buyer = :buyer')->setParameter('buyer', $buyer);
        }

        /** @var array<string, string> $since */
        $since = array_column($builder->getQuery()->getArrayResult(), 'since', 'payment');
        $payments = [];
        foreach (array_keys($since) as $payment) {
            $payments[$payment] = $this->ways->title($payment);
        }

        return [$payments, [] === $since ? null : new \DateTimeImmutable(min($since))];
    }

    /** @return array{table: Table, rows: list<Order>} */
    public function bought(User $buyer, Request $request, string $route): array
    {
        $table = Table::of($request, $route, [
            Column::of('number', t('shop.column.number'), 'o.id'),
            Column::of('total', t('shop.cart.total'), 'o.total'),
            Column::of('payment', t('shop.field.payment'), 'o.payment')->aside(),
            Column::of('arrived', t('shop.column.arrived'), 'o.arrived')->aside(),
            Column::of('status', t('core.column.status'), 'o.status'),
        ], 'arrived', false);

        return self::found($table, $this->em->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.buyer = :buyer')
            ->setParameter('buyer', $buyer));
    }

    /** @return list<Order> */
    public function latest(User $buyer, int $count): array
    {
        return $this->em->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.buyer = :buyer')
            ->setParameter('buyer', $buyer)
            ->orderBy('o.id', \SortDirection::Descending)
            ->setMaxResults($count)
            ->getQuery()
            ->setFetchMode(Order::class, 'items', ClassMetadata::FETCH_EAGER)
            ->getResult();
    }

    public function stage(Order $order, OrderStatus $status): Cancellation|Refusal|null
    {
        if (null !== $order->getFulfillmentId()) {
            return new Refusal(t('shop.refusal.opotopo'));
        }
        if (OrderStatus::Cancelled === $status) {
            $outcome = $this->settlement->cancel($order);
            if ($outcome instanceof Cancellation) {
                $this->announce($order);
            }

            return $outcome;
        }

        try {
            return $this->em->wrapInTransaction(function () use ($order, $status): ?Refusal {
                $refusal = OrderStatus::Done === $status ? $this->ways->handOver($order) : null;
                $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
                if (null !== $refusal || $order->isRefunded()) {
                    return $refusal ?? new Refusal(t('shop.refusal.refunded'));
                }
                if (OrderStatus::Done !== $status) {
                    $this->ways->reopen($order);
                }
                $this->settlement->stage($order, $status);

                return null;
            });
        } catch (OrderRefused $refused) {
            $this->managers->resetManager();
            $order->stage(OrderStatus::Cancelled);

            return $refused->refusal;
        }
    }

    /** @return list<int> */
    public function cancelOverdue(): array
    {
        /** @var list<Order> $overdue */
        $overdue = $this->em->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.status = :awaiting')
            ->andWhere('o.deadline <= :now')
            ->setParameter('awaiting', OrderStatus::AwaitingPayment->value)
            ->setParameter('now', now(), Types::DATETIME_IMMUTABLE)
            ->orderBy('o.id', \SortDirection::Ascending)
            ->getQuery()->getResult();

        $cancelled = [];
        foreach ($overdue as $order) {
            if ($this->settlement->lapse($order)) {
                $this->announce($order);
                $cancelled[] = (int) $order->getId();
            }
        }

        return $cancelled;
    }

    public function announce(Order $order): void
    {
        $context = ['order' => $order];
        $item = (string) $order->getId();
        if (\in_array($order->getStatus(), [OrderStatus::New, OrderStatus::Done], true)) {
            $this->notifier->each($this->users->admins(), ShopEvent::NewOrder, $context, $item, window: $order->getArrived());
        }

        $event = match (true) {
            OrderStatus::Cancelled === $order->getStatus() => ShopEvent::OrderCancelled,
            $order->isPaid() => ShopEvent::OrderPaid,
            default => ShopEvent::OrderTaken,
        };
        $this->notifier->mail($order->getEmail(), $event, $context, $item.($order->isRefunded() ? ' refunded' : ''), $order->getArrived(), $order->getBuyer(), $order);
    }

    /** @return array{table: Table, rows: list<Order>} */
    private static function found(Table $table, QueryBuilder $orders): array
    {
        $term = trim($table->term());
        if ('' !== $term) {
            $match = Filter::matching($orders, $term, ['o.name', 'o.email']);
            $phone = Filter::phone($orders, $term, 'o.phone');
            if (null !== $phone) {
                $match->add($phone);
            }
            $number = Filter::number($term);
            if (null !== $number) {
                $match->add('o.id = :number');
                $orders->setParameter('number', $number);
            }
            $orders->andWhere($match);
        }
        $table->apply($orders);
        $orders->addOrderBy('o.id', \SortDirection::Descending);

        /** @var list<Order> $rows */
        $rows = $table->paginate($orders->getQuery());

        return ['table' => $table, 'rows' => $rows];
    }
}
