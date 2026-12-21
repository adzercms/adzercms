<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Repository;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Organizations\Entity\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Organization> */
class OrganizationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly UserRepository $users)
    {
        parent::__construct($registry, Organization::class);
    }

    /** @return list<Organization> */
    public function ofUser(User $user, bool $activeOnly = false): array
    {
        return $this->side($user, $activeOnly);
    }

    /** @return list<Organization> */
    public function ofOperator(bool $activeOnly = false): array
    {
        return $this->side(null, $activeOnly);
    }

    public function searchQuery(?User $owner, bool $everyone, string $term): QueryBuilder
    {
        $builder = $this->createQueryBuilder('o')->leftJoin('o.user', 'u')->addSelect('u');

        if ($everyone) {
            $builder->andWhere('o.user IS NOT NULL');
        } else {
            $this->ownedBy($builder, $owner);
        }

        if ('' !== trim($term)) {
            $fields = ['o.requisites.name', 'o.requisites.inn'];
            $builder->andWhere($everyone ? $this->users->matchTerm($builder, 'u', $term, fields: $fields) : Filter::matching($builder, $term, $fields));
        }

        return $builder;
    }

    public function sameInn(?User $user, string $inn): ?Organization
    {
        return $this->ownedBy($this->createQueryBuilder('o'), $user)
            ->andWhere('o.requisites.inn = :inn')
            ->setParameter('inn', $inn)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<string> $inns
     *
     * @return array<string, string>
     */
    public function userNamesByInn(array $inns): array
    {
        if ([] === $inns) {
            return [];
        }

        $names = [];
        $rows = $this->createQueryBuilder('o')
            ->select('o.requisites.inn AS inn', 'o.requisites.name AS name')
            ->where('o.user IS NOT NULL')
            ->andWhere('o.requisites.inn IN (:inns)')
            ->setParameter('inns', $inns)
            ->orderBy('o.id', \SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $names[(string) $row['inn']] ??= (string) $row['name'];
        }

        return $names;
    }

    /** @return list<Organization> */
    private function side(?User $user, bool $activeOnly): array
    {
        $builder = $this->ownedBy($this->createQueryBuilder('o'), $user)
            ->orderBy('o.active', \SortDirection::Descending)
            ->addOrderBy('o.id', \SortDirection::Ascending);

        if ($activeOnly) {
            $builder->andWhere('o.active = true');
        }

        return $builder->getQuery()->getResult();
    }

    private function ownedBy(QueryBuilder $builder, ?User $user): QueryBuilder
    {
        return null === $user
            ? $builder->andWhere('o.user IS NULL')
            : $builder->andWhere('o.user = :user')->setParameter('user', $user);
    }
}
