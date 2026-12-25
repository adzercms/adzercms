<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Observed;
use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\TranslatedTexts;
use AdzerCMS\Core\Ui\Placed;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_category')]
#[ORM\Index(name: 'idx_shop_category_position', columns: ['position'])]
#[ORM\Index(name: 'idx_shop_category_parent', columns: ['parent_id'])]
#[Journaled('shop.journal.category', labels: ['name' => 'shop.column.name', 'shortName' => 'shop.field.short_name', 'parent' => 'shop.field.parent', 'commodityCode' => 'shop.field.commodity_code'])]
class Category implements Placed, Recorded, TranslatedRecord
{
    use Commodity;
    use TranslatedTexts;

    public const int NAME = 190;
    public const int SHORT = 60;

    private const string STEP = ' / ';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::SHORT, nullable: true)]
    private ?string $shortName = null;

    public function __construct(
        #[ORM\Column(length: self::NAME)]
        private string $name,
        #[ORM\Column]
        #[Observed]
        private int $position = 0,
        #[ORM\ManyToOne(targetEntity: self::class)]
        private ?self $parent = null,
    ) {
    }

    public static function translated(): array
    {
        return ['name' => self::NAME, 'shortName' => self::SHORT];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->translation('name') ?? $this->name;
    }

    public function getShortName(): ?string
    {
        return $this->translation('shortName') ?? $this->shortName;
    }

    public function label(): string
    {
        return $this->translation('shortName') ?? $this->translation('name') ?? $this->shortName ?? $this->name;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /** @return non-empty-list<self> */
    public function path(): array
    {
        return [...$this->parent?->path() ?? [], $this];
    }

    public function commodityCode(): ?string
    {
        return $this->commodityCode ?? $this->parent?->commodityCode();
    }

    public function title(): string
    {
        return implode(self::STEP, array_map(static fn (self $step): string => $step->getName(), $this->path()));
    }

    public function journalName(): string
    {
        return implode(self::STEP, array_map(static fn (self $step): string => $step->name, $this->path()));
    }

    public function within(self $branch): bool
    {
        return \in_array($branch, $this->path(), true);
    }

    public function change(string $name, ?self $parent, ?string $shortName): void
    {
        $this->name = $name;
        $this->parent = $parent;
        $this->shortName = $shortName;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }
}
