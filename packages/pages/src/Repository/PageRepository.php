<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Repository;

use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PagePath;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Page> */
class PageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Page::class);
    }

    public function published(string $path): ?Page
    {
        return $this->findOneBy(['path' => $path, 'published' => true]);
    }

    public function moved(string $path): ?Page
    {
        $page = $this->createQueryBuilder('p')->innerJoin(PagePath::class, 'f', 'WITH', 'f.page = p')
            ->where('f.path = :path')->andWhere('p.published = true')->setParameter('path', $path)
            ->getQuery()->getOneOrNullResult();

        return $page instanceof Page ? $page : null;
    }

    /**
     * @param list<string> $paths
     *
     * @return list<Page>
     */
    public function holding(array $paths): array
    {
        return [] === $paths ? [] : $this->findBy(['path' => $paths]);
    }

    /** @return list<Page> */
    public function ordered(): array
    {
        return $this->createQueryBuilder('p')->orderBy('p.position')->addOrderBy('p.id')->getQuery()->getResult();
    }

    /** @return list<Page> */
    public function site(): array
    {
        return $this->createQueryBuilder('p')->where('p.published = true')->andWhere('p.unindexed = false')->orderBy('p.position')->addOrderBy('p.id')->getQuery()->getResult();
    }

    public function listed(string $path): ?Page
    {
        return $this->findOneBy(['path' => $path, 'published' => true, 'unindexed' => false]);
    }

    /** @return list<string> */
    public function cards(): array
    {
        return array_values(array_filter($this->createQueryBuilder('p')->select('p.card')->where('p.card IS NOT NULL')->getQuery()->getSingleColumnResult(), is_string(...)));
    }

    /** @return list<Page> */
    public function section(string $root): array
    {
        return $this->createQueryBuilder('p')->where('p.published = true')->andWhere('p.path = :root OR p.path LIKE :under')
            ->setParameter('root', $root)->setParameter('under', $root.'/%')
            ->orderBy('p.position')->addOrderBy('p.id')->getQuery()->getResult();
    }
}
