<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Observed;
use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\TranslatedTexts;
use AdzerCMS\Core\Ui\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_variant')]
#[ORM\Index(name: 'idx_shop_variant_product', columns: ['product_id'])]
#[Journaled('shop.journal.variant', labels: self::LABELS)]
class Variant implements Recorded, TranslatedRecord
{
    use TradeItem;
    use TranslatedTexts;

    public const int NAME = 64;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    #[Observed]
    private ?string $discounted = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'variants')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Product $product,
        #[ORM\Column(length: self::NAME)]
        private string $name,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
        private string $price,
        #[ORM\Column]
        #[Observed]
        private int $position,
    ) {
    }

    public static function translated(): array
    {
        return ['name' => self::NAME];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getName(): string
    {
        return $this->translation('name') ?? $this->name;
    }

    public function journalName(): string
    {
        return $this->product->journalName().', '.$this->name;
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function current(): string
    {
        return $this->discounted ?? $this->price;
    }

    public function was(): ?string
    {
        return null === $this->discounted ? null : $this->price;
    }

    public function change(string $name, string $price, int $position): void
    {
        $this->name = $name;
        if (0 !== Money::compare($price, $this->price)) {
            $this->price = $price;
            $this->discounted = null;
        }
        $this->position = $position;
    }
}
