<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Repository;

use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Balance\Numbering;
use AdzerCMS\Contracts\Account\Identifier;
use AdzerCMS\Core\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BalanceAccount> */
class BalanceAccountRepository extends ServiceEntityRepository implements Identifier
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BalanceAccount::class);
    }

    public function users(array $identifiers): array
    {
        if ([] === $identifiers) {
            return [];
        }

        $numbers = array_map(self::full(...), $identifiers);
        $held = [];
        foreach ($this->createQueryBuilder('a')
            ->select('a.number, IDENTITY(a.user) AS user')
            ->where('a.number IN (:numbers)')
            ->setParameter('numbers', array_values(array_unique($numbers)))
            ->getQuery()
            ->getScalarResult() as $row) {
            $held[(string) $row['number']] = (int) $row['user'];
        }

        $users = [];
        foreach ($numbers as $at => $number) {
            if (isset($held[$number])) {
                $users[$identifiers[$at]] = $held[$number];
            }
        }

        return $users;
    }

    public function logins(array $users): array
    {
        $numbers = [];
        foreach ($this->createQueryBuilder('a')
            ->select('IDENTITY(a.user) AS user, a.number')
            ->where('a.user IN (:users)')
            ->setParameter('users', $users)
            ->getQuery()
            ->getScalarResult() as $row) {
            $numbers[(int) $row['user']] = (string) $row['number'];
        }

        return $numbers;
    }

    public function together(int $user): ?BalanceAccount
    {
        $records = $this->getEntityManager()->getUnitOfWork();
        $held = $records->tryGetById($user, BalanceAccount::class);

        if (false === $held) {
            $users = [$user, ...array_map(intval(...), array_keys($records->getIdentityMap()[User::class] ?? []))];
            $this->createQueryBuilder('a')
                ->addSelect('b')
                ->leftJoin('a.balances', 'b')
                ->where('a.user IN (:users)')
                ->setParameter('users', array_values(array_unique(array_filter($users, static fn (int $id): bool => false === $records->tryGetById($id, BalanceAccount::class)))))
                ->getQuery()
                ->getResult();
            $held = $records->tryGetById($user, BalanceAccount::class);
        }

        return $held instanceof BalanceAccount ? $held : null;
    }

    public function lock(BalanceAccount $account): void
    {
        $this->getEntityManager()->refresh($account, LockMode::PESSIMISTIC_WRITE);
        $this->createQueryBuilder('a')
            ->addSelect('b')
            ->join('a.balances', 'b')
            ->where('a.user = :user')
            ->setParameter('user', $account->getUser())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    public function findByNumber(string $number): ?User
    {
        return $this->findOneBy(['number' => self::full($number)])?->getUser();
    }

    private static function full(string $number): string
    {
        return Numbering::full(BalanceAccount::NUMBER_PREFIX, $number);
    }

    /** @param list<string> $issued */
    public function nextNumber(array $issued = []): string
    {
        return Numbering::next(BalanceAccount::NUMBER_PREFIX, [...$this->createQueryBuilder('a')
            ->select('a.number')
            ->where('a.number LIKE :prefix')
            ->setParameter('prefix', BalanceAccount::NUMBER_PREFIX.'%')
            ->getQuery()
            ->getSingleColumnResult(), ...$issued]);
    }
}
