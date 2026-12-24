<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Ui\Money;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final readonly class Offsets
{
    public function __construct(private Connection $connection, private Kinds $kinds)
    {
    }

    /**
     * @param list<int> $users
     *
     * @return list<Share>
     */
    public function shares(array $users, ?\DateTimeImmutable $until = null): array
    {
        $uncounted = $this->kinds->uncounted();
        $query = $this->connection->createQueryBuilder()
            ->select('e.user_id', 'e.currency', 'e.kind', 'e.subject', 'e.amount', 'CASE WHEN p.advance = TRUE THEN p.id END AS payment')
            ->from('ledger_entry', 'e')
            ->leftJoin('e', 'payment', 'p', 'p.id = e.payment_id')
            ->where('e.user_id IN (:users)')
            ->orderBy('e.user_id')
            ->addOrderBy('e.occurred_at')
            ->addOrderBy('e.id')
            ->setParameter('users', $users, ArrayParameterType::INTEGER);
        if ([] !== $uncounted) {
            $query->andWhere('e.kind NOT IN (:uncounted)')->setParameter('uncounted', $uncounted, ArrayParameterType::STRING);
        }
        if (null !== $until) {
            $query->andWhere('e.occurred_at < :until')->setParameter('until', $until, Types::DATETIME_IMMUTABLE);
        }

        $offsets = [];
        foreach ($query->executeQuery()->iterateAssociative() as $row) {
            $offset = $offsets[$row['user_id'].$row['currency']] ??= new Offset();
            $kind = (string) $row['kind'];
            $subject = null === $row['subject'] ? null : (int) $row['subject'];
            $amount = Money::normalize((string) $row['amount']);

            match (true) {
                !Money::isPositive($amount) => $offset->spend($kind, $subject, Money::sub('0', $amount)),
                null !== $subject => $offset->refund($kind, $subject, $amount),
                default => $offset->credit(null === $row['payment'] ? null : (int) $row['payment'], $amount),
            };
        }

        return array_merge(...array_map(static fn (Offset $offset): array => $offset->shares(), array_values($offsets)));
    }
}
