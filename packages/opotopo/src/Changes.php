<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Opotopo\Entity\Change;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

// ACMS-OTO-0019
final readonly class Changes
{
    private const PORTION = 500;

    public function __construct(private EntityManagerInterface $em, private OpotopoSettings $settings)
    {
    }

    /** @param list<string> $keys */
    public function note(string $catalog, array $keys): void
    {
        if (null === $this->settings->config()) {
            return;
        }

        $table = $this->em->getClassMetadata(Change::class)->getTableName();
        foreach (array_chunk($keys, self::PORTION) as $chunk) {
            $this->em->getConnection()->executeStatement(
                \sprintf('INSERT INTO %s (catalog, item_key) VALUES %s', $table, implode(', ', array_fill(0, \count($chunk), '(?, ?)'))),
                array_merge(...array_map(static fn (string $key): array => [$catalog, $key], $chunk)),
            );
        }
    }

    public function pending(): bool
    {
        return null !== $this->settings->config() && [] !== $this->first(1);
    }

    /** @return list<array{id: int, catalog: string, itemKey: string}> */
    public function first(int $limit = self::PORTION): array
    {
        /** @var list<array{id: int, catalog: string, itemKey: string}> $rows */
        $rows = $this->em->createQuery(\sprintf('SELECT c.id, c.catalog, c.itemKey FROM %s c ORDER BY c.id', Change::class))
            ->setMaxResults($limit)
            ->getArrayResult();

        return $rows;
    }

    /** @param list<int> $ids */
    public function settle(array $ids): void
    {
        $this->em->createQuery(\sprintf('DELETE FROM %s c WHERE c.id IN (:ids)', Change::class))
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->execute();
    }
}
