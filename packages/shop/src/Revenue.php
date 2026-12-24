<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\OrderItem;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class Revenue
{
    private const string SUM = 'SUM(o.total - COALESCE((SELECT SUM(i.price * i.returned) FROM shop_order_item i WHERE i.order_id = o.id), 0))';

    public function __construct(private Connection $connection, private EntityManagerInterface $em)
    {
    }

    public function first(): ?\DateTimeImmutable
    {
        $first = $this->connection->fetchOne('SELECT MIN(sold_at) FROM shop_order');

        return \is_string($first) ? new \DateTimeImmutable($first)->setTime(0, 0) : null;
    }

    /** @return non-empty-array<string, array{orders: int, sum: string}> */
    public function totals(\DateTimeImmutable $since, \DateTimeImmutable $until): array
    {
        /** @var list<array{currency: string, orders: int|string, revenue: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT o.currency, COUNT(*) AS orders, %s AS revenue FROM shop_order o WHERE o.sold_at >= :since AND o.sold_at < :until GROUP BY o.currency ORDER BY o.currency', self::SUM),
            ['since' => $since, 'until' => $until],
            ['since' => Types::DATETIME_IMMUTABLE, 'until' => Types::DATETIME_IMMUTABLE],
        );
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['currency']] = ['orders' => (int) $row['orders'], 'sum' => Money::normalize((string) $row['revenue'])];
        }

        return [] === $totals ? [Money::CURRENCY => ['orders' => 0, 'sum' => Money::normalize('0')]] : array_intersect_key($totals, [Money::CURRENCY => true]) + $totals;
    }

    /** @return list<array{\DateTimeImmutable, string}> */
    public function days(string $currency, \DateTimeImmutable $since, \DateTimeImmutable $until): array
    {
        $sums = $this->connection->fetchAllKeyValue(
            \sprintf('SELECT DATE(o.sold_at) AS day, %s AS revenue FROM shop_order o WHERE o.currency = :currency AND o.sold_at >= :since AND o.sold_at < :until GROUP BY day', self::SUM),
            ['currency' => $currency, 'since' => $since, 'until' => $until],
            ['since' => Types::DATETIME_IMMUTABLE, 'until' => Types::DATETIME_IMMUTABLE],
        );

        $days = [];
        for ($day = $since; $day < $until; $day = $day->modify('+1 day')) {
            $days[] = [$day, Money::normalize((string) ($sums[$day->format('Y-m-d')] ?? '0'))];
        }

        return $days;
    }

    public function products(string $currency): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select(
                'IDENTITY(i.product) AS product',
                'COALESCE(MAX(p.name), MAX(i.name)) AS name',
                'SUM(i.quantity - i.returned) AS units',
                'SUM(i.price * (i.quantity - i.returned)) AS revenue',
                "CASE WHEN p.id IS NULL THEN i.name ELSE '' END AS HIDDEN gone",
            )
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->leftJoin('i.product', 'p')
            ->where('o.currency = :currency')
            ->setParameter('currency', $currency)
            ->groupBy('i.product', 'gone')
            ->having('SUM(i.quantity - i.returned) > 0');
    }
}
