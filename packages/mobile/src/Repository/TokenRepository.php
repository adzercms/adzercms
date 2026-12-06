<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Repository;

use AdzerCMS\Mobile\Entity\Token;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Token> */
class TokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Token::class);
    }

    public function keep(string $token, \DateTimeImmutable $moment): void
    {
        $kept = $this->findOneBy(['token' => $token]);
        if (null === $kept) {
            $this->getEntityManager()->persist(new Token($token, $moment));
        } else {
            $kept->see($moment);
        }

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException) {
            return;
        }
    }

    /** @return array<int, string> */
    public function page(int $after, int $limit): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.id', 't.token')
            ->where('t.id > :after')
            ->setParameter('after', $after)
            ->orderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'token', 'id');
    }

    /** @param array<int, string> $receipts */
    public function sent(array $receipts, \DateTimeImmutable $moment): void
    {
        if ([] === $receipts) {
            return;
        }

        $update = $this->createQueryBuilder('t')->update()->set('t.sent', ':moment')->where('t.id IN (:ids)')
            ->setParameter('moment', $moment, Types::DATETIME_IMMUTABLE)
            ->setParameter('ids', array_keys($receipts), ArrayParameterType::INTEGER);
        $case = [];
        foreach ($receipts as $id => $receipt) {
            $at = \count($case);
            $case[] = \sprintf('WHEN :id%1$d THEN :receipt%1$d', $at);
            $update->setParameter('id'.$at, $id)->setParameter('receipt'.$at, $receipt);
        }

        $update->set('t.receipt', 'CASE t.id '.implode(' ', $case).' ELSE t.receipt END')->getQuery()->execute();
    }

    /** @return array<int, array{receipt: string, sent: \DateTimeImmutable}> */
    public function ripe(\DateTimeImmutable $before): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.id', 't.receipt', 't.sent')
            ->where('t.sent <= :before')
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        $ripe = [];
        foreach ($rows as ['id' => $id, 'receipt' => $receipt, 'sent' => $sent]) {
            $ripe[$id] = ['receipt' => $receipt, 'sent' => $sent];
        }

        return $ripe;
    }

    /** @param list<int> $ids */
    public function clear(array $ids): void
    {
        if ([] !== $ids) {
            $this->createQueryBuilder('t')->update()->set('t.receipt', 'NULL')->set('t.sent', 'NULL')->where('t.id IN (:ids)')
                ->setParameter('ids', $ids, ArrayParameterType::INTEGER)->getQuery()->execute();
        }
    }

    /** @param list<int> $ids */
    public function drop(array $ids): void
    {
        if ([] !== $ids) {
            $this->createQueryBuilder('t')->delete()->where('t.id IN (:ids)')
                ->setParameter('ids', $ids, ArrayParameterType::INTEGER)->getQuery()->execute();
        }
    }
}
