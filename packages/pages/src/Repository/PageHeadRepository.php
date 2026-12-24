<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Repository;

use AdzerCMS\Pages\Entity\PageHead;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PageHead> */
class PageHeadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PageHead::class);
    }

    /** @return array<string, PageHead> */
    public function all(?string $zone): array
    {
        $heads = [];
        foreach ($this->findBy(['zone' => (string) $zone]) as $head) {
            $heads[$head->getPage()] = $head;
        }

        return $heads;
    }

    /** @return array{title: ?string, description: ?string}|array{} */
    public function texts(string $page, ?string $zone): array
    {
        return $this->createQueryBuilder('h')->select('h.title', 'h.description')
            ->where('h.zone = :zone')->andWhere('h.page = :page')->setParameter('zone', (string) $zone)->setParameter('page', $page)
            ->getQuery()->getOneOrNullResult() ?? [];
    }
}
