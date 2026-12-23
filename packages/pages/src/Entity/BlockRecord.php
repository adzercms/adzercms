<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Entity;

use AdzerCMS\Core\Ui\Placed;
use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class BlockRecord implements Placed
{
    public const TYPE = 64;
    public const ANCHOR = 64;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $position = 0;

    /** @var array<string, array<string, array<string, string>>> */
    #[ORM\Column(type: 'json')]
    private array $style = [];

    #[ORM\Column(length: self::ANCHOR, nullable: true)]
    private ?string $anchor = null;

    #[ORM\Column]
    private bool $windowed = false;

    /**
     * @param array<string, string> $values
     */
    public function __construct(
        #[ORM\Column(length: self::TYPE)]
        private string $type,
        #[ORM\Column(name: 'field_values', type: 'json')]
        private array $values = [],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /** @return array<string, string> */
    public function getValues(): array
    {
        return $this->values;
    }

    /** @param array<string, string> $values */
    public function fill(array $values): void
    {
        $this->values = $values;
    }

    /** @return array<string, array<string, array<string, string>>> */
    public function getStyle(): array
    {
        return $this->style;
    }

    /** @param array<string, array<string, array<string, string>>> $style */
    public function restyle(array $style): void
    {
        $this->style = $style;
    }

    public function getAnchor(): ?string
    {
        return $this->anchor;
    }

    public function isWindowed(): bool
    {
        return $this->windowed;
    }

    /** @return array{anchor?: non-falsy-string, window?: true} */
    public function marks(): array
    {
        return array_filter(['anchor' => $this->anchor, 'window' => $this->windowed]);
    }

    public function mark(string $anchor, bool $windowed): void
    {
        $this->anchor = '' === $anchor ? null : $anchor;
        $this->windowed = $windowed;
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
