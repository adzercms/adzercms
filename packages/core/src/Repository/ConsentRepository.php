<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\Consent;
use AdzerCMS\Core\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Consent> */
class ConsentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consent::class);
    }

    /**
     * @param list<User> $users
     *
     * @return list<Consent>
     */
    public function standing(ConsentKind $kind, array $users): array
    {
        return [] === $users ? [] : $this->findBy(['user' => $users, 'kind' => $kind, 'withdrawnAt' => null]);
    }

    /** @return list<int> */
    public function agreed(ConsentKind $kind): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('c')
            ->select('DISTINCT u.id')
            ->join('c.user', 'u')
            ->where('c.kind = :kind', 'c.withdrawnAt IS NULL', 'u.status = :active')
            ->setParameter('kind', $kind)
            ->setParameter('active', Status::Active)
            ->orderBy('u.id', \SortDirection::Ascending)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    public function latest(ConsentKind $kind, User $user): ?Consent
    {
        return $this->findOneBy(['user' => $user, 'kind' => $kind], ['id' => 'DESC']);
    }
}
