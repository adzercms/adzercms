<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Table;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CabinetNotice> */
final class CabinetNoticeRepository extends ServiceEntityRepository
{
    use Idempotent;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CabinetNotice::class);
    }

    /** @return list<CabinetNotice> */
    public function page(User $user, bool $unread, Table $table): array
    {
        $builder = $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->setParameter('user', $user);
        if ($unread) {
            $builder->andWhere('n.readAt IS NULL');
        }
        $table->search($builder, 'n.title', 'n.body')->apply($builder);

        return $table->paginate($builder->addOrderBy('n.id', \SortDirection::Descending)->getQuery());
    }

    /** @return list<CabinetNotice> */
    public function latest(User $user, int $count): array
    {
        return $this->findBy(['user' => $user], ['id' => 'DESC'], $count);
    }

    public function readAll(User $user, \DateTimeImmutable $moment): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.readAt', ':moment')
            ->where('n.user = :user')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('moment', $moment, Types::DATETIME_IMMUTABLE)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    public function sweep(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('n')
            ->delete()
            ->where('n.createdAt < :before')
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
