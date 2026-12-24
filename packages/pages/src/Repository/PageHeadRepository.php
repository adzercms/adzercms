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
    public function all(): array
    {
        $heads = [];
        foreach ($this->findAll() as $head) {
            $heads[$head->getPage()] = $head;
        }

        return $heads;
    }

    /** @return array{title: ?string, description: ?string}|array{} */
    public function texts(string $page): array
    {
        return $this->createQueryBuilder('h')->select('h.title', 'h.description')->where('h.page = :page')->setParameter('page', $page)->getQuery()->getOneOrNullResult() ?? [];
    }
}
