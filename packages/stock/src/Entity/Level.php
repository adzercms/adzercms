<?php

declare(strict_types=1);

namespace AdzerCMS\Stock\Entity;

use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Sale\Offer;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'stock_level')]
#[ORM\Index(name: 'idx_stock_level_product', columns: ['product_id', 'quantity'])]
#[ORM\UniqueConstraint(name: 'uniq_stock_level_variant', columns: ['variant_id'])]
class Level
{
    public const int LIMIT = 999_999_999;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Product $product,
        #[ORM\OneToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Variant $variant,
        #[ORM\Column]
        private int $quantity,
    ) {
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function key(): string
    {
        return Offer::join((int) $this->product->getId(), $this->variant?->getId());
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }
}
