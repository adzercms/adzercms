<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Entity\Login;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Filter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

use function Symfony\Component\Clock\now;

/** @extends ServiceEntityRepository<Login> */
final class LoginRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Login::class);
    }

    public function seen(string $handle): ?\DateTimeImmutable
    {
        $seen = $this->createQueryBuilder('l')
            ->select('l.seenAt')
            ->where('l.handle = :handle')
            ->andWhere('l.live = true')
            ->setParameter('handle', $handle)
            ->getQuery()
            ->getOneOrNullResult();

        return $seen['seenAt'] ?? null;
    }

    public function see(string $handle): void
    {
        $this->createQueryBuilder('l')
            ->update()
            ->set('l.seenAt', ':now')
            ->where('l.handle = :handle')
            ->setParameter('now', now(), Types::DATETIME_IMMUTABLE)
            ->setParameter('handle', $handle)
            ->getQuery()
            ->execute();
    }

    public function remark(string $handle, User $user): void
    {
        $mark = $user->mark();
        $this->createQueryBuilder('l')
            ->update()
            ->set('l.mark', ':mark')
            ->set('l.email', ':email')
            ->where('l.handle = :handle')
            ->andWhere('l.user = :user')
            ->setParameter('mark', $mark->key)
            ->setParameter('email', $mark->email)
            ->setParameter('handle', $handle)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    /** @return list<Login> */
    public function live(User $user): array
    {
        return $this->findBy(['user' => $user, 'live' => true]);
    }

    /** @return list<Login> */
    public function latest(User $user, int $limit): array
    {
        return $this->findBy(['user' => $user], ['seenAt' => 'DESC', 'enteredAt' => 'DESC'], $limit);
    }

    public function searchQuery(User $user, string $term): QueryBuilder
    {
        $builder = $this->createQueryBuilder('l')->where('l.user = :user')->setParameter('user', $user);
        if ('' !== $term) {
            $builder->andWhere(Filter::matching($builder, $term, ['l.device', 'l.place', 'l.address']));
        }

        return $builder;
    }

    /** @return list<array{day: \DateTimeImmutable, number: int, user: User}> */
    public function scattered(\DateTimeImmutable $since, int $limit): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            <<<'SQL'
                SELECT user_id, DATE(entered_at) AS day, COUNT(DISTINCT address) AS number
                FROM login
                WHERE seen_at >= :since AND entered_at >= :since
                GROUP BY user_id, DATE(entered_at)
                HAVING COUNT(DISTINCT address) > :limit
                SQL,
            ['since' => $since, 'limit' => $limit],
            ['since' => Types::DATETIME_IMMUTABLE, 'limit' => Types::INTEGER],
        );
        $users = [];
        foreach ($this->getEntityManager()->getRepository(User::class)->findBy(['id' => array_column($rows, 'user_id')]) as $user) {
            $users[(int) $user->getId()] = $user;
        }

        return array_map(static fn (array $row): array => [
            'day' => new \DateTimeImmutable((string) $row['day']),
            'number' => (int) $row['number'],
            'user' => $users[(int) $row['user_id']],
        ], $rows);
    }

    public function end(User $user, string $handle): int
    {
        return $this->ending()
            ->andWhere('l.user = :user')
            ->andWhere('l.handle = :handle')
            ->setParameter('user', $user)
            ->setParameter('handle', $handle)
            ->getQuery()
            ->execute();
    }

    public function endOthers(User $user, ?string $kept): int
    {
        $ending = $this->ending()->andWhere('l.user = :user')->setParameter('user', $user);
        if (null !== $kept) {
            $ending->andWhere('l.handle <> :kept')->setParameter('kept', $kept);
        }

        return $ending->getQuery()->execute();
    }

    public function close(string $handle): void
    {
        $this->ending()
            ->andWhere('l.handle = :handle')
            ->setParameter('handle', $handle)
            ->getQuery()
            ->execute();
    }

    public function sweep(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('l')
            ->delete()
            ->where('l.seenAt < :before')
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }

    private function ending(): QueryBuilder
    {
        return $this->createQueryBuilder('l')->update()->set('l.live', 'false')->where('l.live = true');
    }
}
