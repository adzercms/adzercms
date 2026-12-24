<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Entity;

use AdzerCMS\Core\Http\RouteKey;
use AdzerCMS\Pages\Repository\PageHeadRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PageHeadRepository::class)]
#[ORM\Table(name: 'page_heads')]
#[ORM\UniqueConstraint(name: 'uniq_page_heads_page', columns: ['zone', 'page'])]
class PageHead
{
    use Zoned;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: Page::TITLE, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    public function __construct(
        #[ORM\Column(length: RouteKey::LENGTH)]
        private string $page,
        ?string $zone,
    ) {
        $this->zone = (string) $zone;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPage(): string
    {
        return $this->page;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function edit(?string $title, ?string $description): void
    {
        $this->title = $title;
        $this->description = $description;
    }
}
