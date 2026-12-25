<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Observed;
use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\TranslatedTexts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Placed;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity]
#[ORM\Table(name: 'shop_product')]
#[ORM\Index(name: 'idx_shop_product_category', columns: ['category_id'])]
#[ORM\Index(name: 'idx_shop_product_active_position', columns: ['active', 'position'])]
#[ORM\Index(name: 'idx_shop_product_active_lowest', columns: ['active', 'lowest'])]
#[ORM\Index(name: 'idx_shop_product_active_sold', columns: ['active', 'sold', 'id'])]
#[ORM\Index(name: 'idx_shop_product_removed', columns: ['removed'])]
#[Journaled('shop.journal.product', labels: [
    ...self::LABELS,
    'category' => 'shop.column.category',
    'description' => 'shop.field.description',
    'brand' => 'shop.field.brand',
    'active' => 'core.state.active',
    'removed' => 'shop.column.removed',
    'commodityCode' => 'shop.field.commodity_code',
])]
class Product implements Placed, Recorded, TranslatedRecord
{
    use Commodity;
    use TradeItem;
    use TranslatedTexts;

    public const int NAME = 190;
    public const int BRAND = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: self::BRAND, nullable: true)]
    private ?string $brand = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $price = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    #[Observed]
    private string $lowest = '0';

    #[ORM\Column(options: ['default' => 0])]
    #[Observed]
    private int $sold = 0;

    #[ORM\Column(options: ['default' => false])]
    #[Observed]
    private bool $popular = false;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $removed = null;

    #[ORM\Column]
    #[Observed]
    private int $position = 0;

    /** @var Collection<int, Variant> */
    #[ORM\OneToMany(targetEntity: Variant::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $variants;

    /** @var Collection<int, Photo> */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $photos;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Category $category,
        #[ORM\Column(length: self::NAME)]
        private string $name,
    ) {
        $this->variants = new ArrayCollection();
        $this->photos = new ArrayCollection();
    }

    public static function translated(): array
    {
        return ['name' => self::NAME, 'description' => null];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function getName(): string
    {
        return $this->translation('name') ?? $this->name;
    }

    public function journalName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->translation('description') ?? $this->description;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function commodityCode(): ?string
    {
        return $this->commodityCode ?? $this->category->commodityCode();
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getRemoved(): ?\DateTimeImmutable
    {
        return $this->removed;
    }

    /** @return list<Variant> */
    public function getVariants(): array
    {
        return array_values($this->variants->toArray());
    }

    public function variant(?int $id): ?Variant
    {
        return $this->variants->findFirst(static fn (int $key, Variant $variant): bool => $variant->getId() === $id);
    }

    /** @return list<Photo> */
    public function getPhotos(): array
    {
        return array_values($this->photos->toArray());
    }

    public function photo(): ?string
    {
        $photo = $this->photos->first();

        return false === $photo ? null : $photo->getFile();
    }

    public function lowest(): string
    {
        return $this->lowest;
    }

    public function isPopular(): bool
    {
        return $this->popular;
    }

    public function change(Category $category, string $name, ?string $description, bool $active): void
    {
        $this->category = $category;
        $this->name = $name;
        $this->description = $description;
        $this->active = $active;
    }

    // ACMS-SHOP-0336
    public function remove(): void
    {
        $this->active = false;
        $this->removed ??= now();
    }

    public function restore(): void
    {
        $this->removed = null;
    }

    public function brandAs(?string $brand): void
    {
        $this->brand = $brand;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }

    /**
     * @param array<int, array{id: ?int, name: string, price: string}> $rows
     *
     * @return array<int, Variant>
     */
    public function vary(?string $price, array $rows): array
    {
        $kept = array_filter(array_column($rows, 'id'));
        foreach ($this->variants as $variant) {
            if (!\in_array($variant->getId(), $kept, true)) {
                $this->variants->removeElement($variant);
            }
        }
        $varied = [];
        $position = 0;
        foreach ($rows as $index => $row) {
            ++$position;
            $variant = null === $row['id'] ? null : $this->variant($row['id']);
            if (null === $variant) {
                $variant = new Variant($this, $row['name'], $row['price'], $position);
                $this->variants->add($variant);
            } else {
                $variant->change($row['name'], $row['price'], $position);
            }
            $varied[$index] = $variant;
        }
        $prices = array_map(static fn (Variant $variant): string => $variant->current(), array_values($varied));
        if ([] !== $prices) {
            $this->price = null;
            $this->lowest = array_reduce($prices, Money::least(...), $prices[0]);
        } elseif (null === $price || null === $this->price || 0 !== Money::compare($price, $this->price)) {
            $this->price = $price;
            $this->lowest = $price ?? '0';
        }

        return $varied;
    }

    public function show(string $file): void
    {
        $this->photos->add(new Photo($this, $file, max([0, ...array_map(static fn (Photo $photo): int => $photo->getPosition(), $this->getPhotos())]) + 1));
    }

    /** @param list<string> $files */
    public function keep(array $files): void
    {
        foreach ($this->getPhotos() as $photo) {
            $place = array_search($photo->getFile(), $files, true);
            if (false === $place) {
                $this->photos->removeElement($photo);
            } else {
                $photo->place($place + 1);
            }
        }
    }
}
