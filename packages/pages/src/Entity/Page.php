<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Entity;

use AdzerCMS\Core\Ui\Placed;
use AdzerCMS\Pages\Repository\PageRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PageRepository::class)]
#[ORM\Table(name: 'pages')]
#[ORM\UniqueConstraint(name: 'uniq_pages_path', columns: ['zone', 'path'])]
#[ORM\Index(name: 'idx_pages_position', columns: ['zone', 'position'])]
class Page implements Placed
{
    use Zoned;

    public const ROOT = '/';
    public const SEGMENTS = '[\p{Ll}\p{Nd}-]+(?:/[\p{Ll}\p{Nd}-]+)*';
    public const FORMER = self::FORMER_SEGMENT.'(?:/'.self::FORMER_SEGMENT.')*';
    public const PATH = 190;
    public const TITLE = 190;
    public const MENU = 64;
    public const CARD = 64;
    private const FORMER_SEGMENT = '[\p{L}\p{M}\p{N}\-._\~!$&\'()*+,;=:@]+';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private bool $published = false;

    #[ORM\Column(length: self::MENU, nullable: true)]
    private ?string $menuLabel = null;

    #[ORM\Column(length: self::CARD, nullable: true)]
    private ?string $card = null;

    #[ORM\Column]
    private bool $headerHidden = false;

    #[ORM\Column]
    private bool $footerHidden = false;

    #[ORM\Column]
    private bool $unindexed = false;

    public function __construct(
        #[ORM\Column(length: self::TITLE)]
        private string $title,
        #[ORM\Column(length: self::PATH)]
        private string $path,
        ?string $zone = null,
    ) {
        $this->zone = (string) $zone;
    }

    public static function parse(string $input, string $segments = self::SEGMENTS): ?string
    {
        $path = mb_strtolower(trim($input));
        if ('' === $path) {
            return null;
        }
        $path = self::ROOT.trim($path, '/');

        return mb_strlen($path) <= self::PATH && (self::ROOT === $path || 1 === preg_match('~^/'.$segments.'$~u', $path)) ? $path : null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function getMenuLabel(): ?string
    {
        return $this->menuLabel;
    }

    public function getCard(): ?string
    {
        return $this->card;
    }

    public function isHeaderHidden(): bool
    {
        return $this->headerHidden;
    }

    public function isFooterHidden(): bool
    {
        return $this->footerHidden;
    }

    public function isUnindexed(): bool
    {
        return $this->unindexed;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }

    public function edit(string $title, string $path, ?string $description, bool $published, ?string $menuLabel): void
    {
        $this->title = $title;
        $this->path = $path;
        $this->description = $description;
        $this->published = $published;
        $this->menuLabel = $menuLabel;
    }

    public function repeat(self $page): void
    {
        $this->description = $page->description;
        $this->menuLabel = $page->menuLabel;
        $this->card = $page->card;
        $this->present($page->headerHidden, $page->footerHidden, $page->unindexed);
    }

    public function picture(?string $card): void
    {
        $this->card = $card;
    }

    public function present(bool $headerHidden, bool $footerHidden, bool $unindexed): void
    {
        $this->headerHidden = $headerHidden;
        $this->footerHidden = $footerHidden;
        $this->unindexed = $unindexed;
    }
}
