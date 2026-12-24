<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Entity;

use AdzerCMS\Contracts\Module\Category;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Core\Composer\Localized;
use AdzerCMS\Core\Composer\Package;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Moderation\DecisionNotice;
use AdzerCMS\Core\Moderation\Moderated;
use AdzerCMS\Core\Photo\PhotoRecord;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Placed;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Extensions\ExtensionEvent;
use AdzerCMS\Extensions\ExtensionImages;
use AdzerCMS\Extensions\ExtensionState;
use AdzerCMS\Extensions\Repository\ExtensionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ExtensionRepository::class)]
#[ORM\Table(name: 'extension')]
#[ORM\UniqueConstraint(name: 'uniq_extension_name', columns: ['name'])]
#[ORM\Index(name: 'idx_extension_position', columns: ['position'])]
#[ORM\Index(name: 'idx_extension_decision', columns: ['decision', 'position'])]
#[ORM\Index(name: 'idx_extension_state', columns: ['state', 'position'])]
class Extension implements Placed, Moderated, PhotoRecord
{
    public const PRICE = '99999999.99';
    private const VERSION = 64;
    private const LINK = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'user_id', onDelete: 'CASCADE')]
    private ?ExtensionAuthor $author;

    #[ORM\Column(length: 16, enumType: Decision::class)]
    private Decision $decision;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(length: 16, enumType: ExtensionState::class)]
    private ExtensionState $state;

    #[ORM\Column(length: ExtensionAuthor::KEY, nullable: true)]
    private ?string $authorKey = null;

    #[ORM\Column(length: 190)]
    private string $name = '';

    #[ORM\Column(length: 24, enumType: ExtensionType::class)]
    private ExtensionType $type = ExtensionType::Module;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $price = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $demo = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $images = [];

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $title = null;

    /** @var array<string, string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $titleTranslations = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var array<string, string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $descriptionTranslations = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $version = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $source = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $homepage = null;

    #[ORM\Column(type: Types::GUID, nullable: true)]
    private ?string $advertisement = null;

    /** @var Collection<int, ExtensionCategory> */
    #[ORM\OneToMany(targetEntity: ExtensionCategory::class, mappedBy: 'extension', cascade: ['persist'], orphanRemoval: true)]
    private Collection $categories;

    public function __construct(?ExtensionAuthor $author = null)
    {
        $this->author = $author;
        $this->decision = null === $author ? Decision::Published : Decision::Pending;
        $this->categories = new ArrayCollection();
        $this->state = $this->resolve();
    }

    public static function photoPlaces(): array
    {
        return ['images' => ExtensionImages::PLACE];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): ?ExtensionAuthor
    {
        return $this->author;
    }

    public function getDecision(): Decision
    {
        return $this->decision;
    }

    public function decisions(): array
    {
        return $this->decision->next();
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): ExtensionType
    {
        return $this->type;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function getDemo(): ?string
    {
        return $this->demo;
    }

    /** @return list<string> */
    public function getImages(): array
    {
        return $this->images;
    }

    public function getCover(): ?string
    {
        return $this->images[0] ?? null;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getTitle(): Localized
    {
        return new Localized($this->title ?? $this->name, $this->titleTranslations ?? []);
    }

    public function getDescription(): ?Localized
    {
        return null === $this->description ? null : new Localized($this->description, $this->descriptionTranslations ?? []);
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function isReleased(): bool
    {
        return null !== $this->version && Package::stable($this->version);
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function getHomepage(): ?string
    {
        return $this->homepage;
    }

    public function getAdvertisement(): ?string
    {
        return $this->advertisement;
    }

    /** @return list<Category> */
    public function getCategories(): array
    {
        return Category::ordered($this->categories->map(static fn (ExtensionCategory $held): Category => $held->getCategory())->toArray());
    }

    public function state(): ExtensionState
    {
        return $this->state;
    }

    public function stored(): Stored
    {
        return new Stored('extension/'.$this->id, [$this->name, $this->type, null === $this->author ? $this->price : null, $this->demo, $this->images]);
    }

    public function submission(): Stored
    {
        return new Stored('extension_submission/'.$this->id, [$this->name, $this->type, $this->price, $this->demo, $this->images, $this->version, $this->decision, $this->reason]);
    }

    public function decide(Decision $decision, ?string $reason = null): void
    {
        $this->decision = $decision;
        $this->reason = $reason;
        $this->state = $this->resolve();
    }

    public function decisionNotice(): DecisionNotice
    {
        $author = $this->author ?? throw new \LogicException('an operator entry is published by its creation');

        return new DecisionNotice($author->getUser(), ExtensionEvent::Decision, "extensions\0".$this->id, ['name' => $this->name, 'state' => $this->state->label()]);
    }

    public function revise(): void
    {
        if (Decision::Rejected === $this->decision || Decision::Withdrawn === $this->decision) {
            $this->decide(Decision::Pending);
        }
    }

    public function describe(string $name, ExtensionType $type, ?string $price, ?string $demo): self
    {
        if ($name !== $this->name) {
            $this->know(null);
        }

        $this->name = $name;
        $this->type = $type;
        $this->price = $price;
        $this->demo = $demo;

        return $this;
    }

    public function know(?Package $package, ?string $advertisement = null): self
    {
        $this->advertisement = $advertisement;
        $title = $package?->title;
        $this->title = null === $title || '' === $title->source ? null : $title->source;
        $this->titleTranslations = $title?->translations;
        $this->description = $package?->description->source;
        $this->descriptionTranslations = $package?->description->translations;
        $this->version = self::fit($package?->version, self::VERSION);
        $this->source = self::fit($package?->source, self::LINK);
        $this->homepage = self::fit($package?->homepage, self::LINK);
        $this->authorKey = self::fit($package?->author, ExtensionAuthor::KEY);
        $this->state = $this->resolve();
        if (null !== $this->author) {
            $this->price = null !== $package?->price && Money::compare($package->price, self::PRICE) <= 0 ? $package->price : null;
        }

        $categories = $package->categories ?? [];
        foreach ($this->categories as $held) {
            if (!\in_array($held->getCategory(), $categories, true)) {
                $this->categories->removeElement($held);
            }
        }
        foreach ($categories as $category) {
            if (!$this->categories->exists(static fn (int $key, ExtensionCategory $held): bool => $category === $held->getCategory())) {
                $this->categories->add(new ExtensionCategory($this, $category));
            }
        }

        return $this;
    }

    /** @param list<string> $images */
    public function picture(array $images): self
    {
        $this->images = $images;

        return $this;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }

    private function resolve(): ExtensionState
    {
        return match (true) {
            Decision::Pending === $this->decision => ExtensionState::Pending,
            Decision::Rejected === $this->decision => ExtensionState::Rejected,
            Decision::Withdrawn === $this->decision => ExtensionState::Withdrawn,
            null === $this->version => ExtensionState::Missing,
            null !== $this->author && $this->authorKey !== $this->author->getKey() => ExtensionState::Unclaimed,
            default => ExtensionState::Published,
        };
    }

    private static function fit(?string $value, int $length): ?string
    {
        return null !== $value && mb_strlen($value) <= $length ? $value : null;
    }
}
