<?php

declare(strict_types=1);

namespace AdzerCMS\Stock\Entity;

use AdzerCMS\Shop\Entity\OrderItem;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'stock_hold')]
#[ORM\Index(name: 'idx_stock_hold_level', columns: ['level_id'])]
class Hold
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private OrderItem $item,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Level $level,
        #[ORM\Column]
        private int $quantity,
    ) {
    }

    public function getItem(): OrderItem
    {
        return $this->item;
    }

    public function getLevel(): Level
    {
        return $this->level;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function release(int $quantity): int
    {
        $released = min($this->quantity, $quantity);
        $this->quantity -= $released;

        return $released;
    }
}
