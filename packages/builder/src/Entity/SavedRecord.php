<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Entity;

use AdzerCMS\Pages\Entity\BlockRecord;
use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class SavedRecord extends BlockRecord
{
    public const NAME = 120;

    /**
     * @param array<string, string> $values
     */
    public function __construct(
        #[ORM\Column(length: self::NAME)]
        private string $name,
        string $type,
        array $values = [],
    ) {
        parent::__construct($type, $values);
    }

    public function getName(): string
    {
        return $this->name;
    }
}
