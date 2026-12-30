<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Notice\Status;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Notice> */
final class NoticeRepository extends ServiceEntityRepository
{
    use Idempotent;

    public function __construct(ManagerRegistry $registry, private readonly UserRepository $users)
    {
        parent::__construct($registry, Notice::class);
    }

    /** @return list<Notice> */
    public function deferred(): array
    {
        return $this->findBy(['status' => Status::Deferred], ['id' => 'ASC']);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Notice>
     */
    public function numbered(array $ids): array
    {
        return $this->createQueryBuilder('n')
            ->leftJoin('n.user', 'u')
            ->addSelect('u')
            ->where('n.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    public function sweep(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('n')
            ->delete()
            ->where('n.createdAt < :before')
            ->andWhere('n.status <> :deferred')
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->setParameter('deferred', Status::Deferred)
            ->getQuery()
            ->execute();
    }

    /** @return list<string> */
    public function events(): array
    {
        return array_column($this->createQueryBuilder('n')
            ->select('DISTINCT n.event')
            ->orderBy('n.event', \SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult(), 'event');
    }

    public function firstYear(string $channel, \DateTimeImmutable $fallback): int
    {
        $first = $this->createQueryBuilder('n')
            ->select('MIN(n.createdAt)')
            ->where('n.channel = :channel')
            ->setParameter('channel', $channel)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) (\is_string($first) ? new \DateTimeImmutable($first) : $fallback)->format('Y');
    }

    /** @return list<Notice> */
    public function journal(string $channel, Period $period, Table $table): array
    {
        $builder = $period->narrow($this->createQueryBuilder('n')
            ->leftJoin('n.user', 'u')
            ->addSelect('u')
            ->where('n.channel = :channel')
            ->setParameter('channel', $channel), 'n.createdAt');

        if ('' !== $table->term()) {
            $builder->andWhere($this->users->matchTerm($builder, 'u', $table->term(), fields: ['n.recipient', 'n.body']));
        }

        return self::page($builder, $table);
    }

    /** @return list<Notice> */
    public function ofUser(int $user, Table $table): array
    {
        $builder = $this->createQueryBuilder('n')->where('n.user = :user')->setParameter('user', $user);
        $table->search($builder, 'n.recipient', 'n.body');

        return self::page($builder, $table);
    }

    /** @return list<Notice> */
    private static function page(QueryBuilder $builder, Table $table): array
    {
        $table->apply($builder);

        return $table->paginate($builder->addOrderBy('n.id', \SortDirection::Descending)->getQuery());
    }
}
