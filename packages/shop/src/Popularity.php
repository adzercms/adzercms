<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

use function Symfony\Component\Clock\now;

final readonly class Popularity
{
    public const int SHARE = 10;
    private const string WINDOW = '-1 year';

    public function __construct(private Connection $connection)
    {
    }

    public function recount(): int
    {
        return $this->connection->transactional(function (): int {
            $products = $this->connection->fetchAllAssociative(
                <<<'SQL'
                    SELECT p.id, p.active, p.sold, p.popular, COALESCE(s.units, 0) AS units
                    FROM shop_product p
                    LEFT JOIN (
                        SELECT i.product_id, SUM(i.quantity) AS units
                        FROM shop_order_item i
                        INNER JOIN shop_order o ON o.id = i.order_id
                        WHERE o.arrived >= :since AND o.status <> :cancelled AND (o.paid = TRUE OR o.status = :done)
                        GROUP BY i.product_id
                    ) s ON s.product_id = p.id
                    WHERE p.sold > 0 OR s.units > 0
                    ORDER BY units DESC, p.id DESC
                    SQL,
                ['since' => now(self::WINDOW), 'cancelled' => OrderStatus::Cancelled->value, 'done' => OrderStatus::Done->value],
                ['since' => Types::DATETIME_IMMUTABLE],
            );

            $marks = (int) ceil(\count(array_filter($products, self::sells(...))) / self::SHARE);
            $changed = 0;
            foreach ($products as $product) {
                $sold = (int) $product['units'];
                $popular = self::sells($product) && $marks-- > 0;
                if ($sold !== (int) $product['sold'] || $popular !== (bool) $product['popular']) {
                    $this->connection->update('shop_product', ['sold' => $sold, 'popular' => $popular], ['id' => $product['id']], ['popular' => Types::BOOLEAN]);
                    ++$changed;
                }
            }

            return $changed;
        });
    }

    /** @param array<string, mixed> $product */
    private static function sells(array $product): bool
    {
        return (bool) $product['active'] && (int) $product['units'] > 0;
    }
}
