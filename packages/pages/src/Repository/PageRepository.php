<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Repository;

use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PagePath;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Page> */
class PageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Page::class);
    }

    public function published(string $path, ?string $zone): ?Page
    {
        return $this->findOneBy(['zone' => (string) $zone, 'path' => $path, 'published' => true]);
    }

    public function moved(string $path, ?string $zone): ?Page
    {
        $page = $this->createQueryBuilder('p')->innerJoin(PagePath::class, 'f', 'WITH', 'f.page = p')
            ->where('f.zone = :zone')->andWhere('f.path = :path')->andWhere('p.published = true')
            ->setParameter('zone', (string) $zone)->setParameter('path', $path)
            ->getQuery()->getOneOrNullResult();

        return $page instanceof Page ? $page : null;
    }

    /**
     * @param list<string> $paths
     *
     * @return list<Page>
     */
    public function holding(array $paths, ?string $zone): array
    {
        return [] === $paths ? [] : $this->findBy(['zone' => (string) $zone, 'path' => $paths]);
    }

    /** @return list<Page> */
    public function ordered(?string $zone): array
    {
        return $this->ofZone($zone)->getQuery()->getResult();
    }

    /** @return list<Page> */
    public function site(?string $zone): array
    {
        return $this->ofZone($zone)->andWhere('p.published = true')->andWhere('p.unindexed = false')->getQuery()->getResult();
    }

    public function listed(string $path, ?string $zone): ?Page
    {
        return $this->findOneBy(['zone' => (string) $zone, 'path' => $path, 'published' => true, 'unindexed' => false]);
    }

    /** @return list<string> */
    public function cards(): array
    {
        return array_values(array_filter($this->createQueryBuilder('p')->select('p.card')->where('p.card IS NOT NULL')->getQuery()->getSingleColumnResult(), is_string(...)));
    }

    /** @return list<Page> */
    public function section(string $root, ?string $zone): array
    {
        return $this->ofZone($zone)->andWhere('p.published = true')->andWhere('p.path = :root OR p.path LIKE :under')
            ->setParameter('root', $root)->setParameter('under', $root.'/%')
            ->getQuery()->getResult();
    }

    private function ofZone(?string $zone): QueryBuilder
    {
        return $this->createQueryBuilder('p')->where('p.zone = :zone')->setParameter('zone', (string) $zone)->orderBy('p.position')->addOrderBy('p.id');
    }
}
