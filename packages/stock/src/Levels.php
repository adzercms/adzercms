<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Stock\Entity\Level;
use Doctrine\ORM\EntityManagerInterface;

final readonly class Levels
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @param list<Product> $products
     *
     * @return array<array-key, Level>
     */
    public function of(array $products): array
    {
        $levels = [];
        foreach ($this->em->getRepository(Level::class)->findBy(['product' => $products], ['id' => 'ASC']) as $level) {
            $levels[$level->key()] = $level;
        }

        return $levels;
    }

    /** @return array<mixed> */
    public function counted(Product $product): array
    {
        return $this->em->createQueryBuilder()
            ->select('IDENTITY(l.variant)')
            ->from(Level::class, 'l')
            ->where('l.product = :product')
            ->setParameter('product', $product)
            ->orderBy('l.id', \SortDirection::Ascending)
            ->getQuery()->getSingleColumnResult();
    }

    public function take(Level $level, int $quantity): bool
    {
        return 1 === $this->em->getConnection()->executeStatement(
            'UPDATE stock_level SET quantity = quantity - :quantity WHERE id = :level AND quantity >= :quantity',
            ['quantity' => $quantity, 'level' => $level->getId()],
        );
    }

    public function add(Level $level, int $quantity): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE stock_level SET quantity = quantity + :quantity WHERE id = :level',
            ['quantity' => $quantity, 'level' => $level->getId()],
        );
    }
}
