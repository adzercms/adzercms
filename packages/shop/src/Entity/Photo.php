<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Core\Photo\PhotoRecord;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_photo')]
#[ORM\Index(name: 'idx_shop_photo_product', columns: ['product_id'])]
class Photo implements PhotoRecord
{
    public const int FILE = 64;
    public const string PLACE = 'shop';
    public const int SIDE = 1600;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'photos')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Product $product,
        #[ORM\Column(length: self::FILE)]
        private string $file,
        #[ORM\Column]
        private int $position,
    ) {
    }

    public static function photoPlaces(): array
    {
        return ['file' => self::PLACE];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }
}
