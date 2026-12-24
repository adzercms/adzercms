<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Builder\ProjectFile;
use AdzerCMS\Pages\Entity\BlockRecord;

/** @phpstan-import-type FileBlock from ProjectFile */
final class VersionBlock extends BlockRecord
{
    /** @param FileBlock $block */
    public function __construct(private readonly int $number, array $block)
    {
        parent::__construct($block['type'], $block['values']);
        $this->restyle($block['style']);
        $this->mark($block['anchor'] ?? '', $block['window'] ?? false);
    }

    public function getId(): int
    {
        return $this->number;
    }
}
