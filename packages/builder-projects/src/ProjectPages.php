<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Builder\ProjectFile;
use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectBlock;
use AdzerCMS\BuilderProjects\Entity\ProjectPage;
use AdzerCMS\BuilderProjects\Repository\ProjectBlockRepository;
use AdzerCMS\BuilderProjects\Repository\ProjectPageRepository;

/** @phpstan-import-type FilePage from ProjectFile */
final readonly class ProjectPages
{
    public function __construct(
        private ProjectPageRepository $pages,
        private ProjectBlockRepository $blocks,
    ) {
    }

    /** @return list<FilePage> */
    public function of(Project $project): array
    {
        $held = [];
        foreach ($this->blocks->ofProject($project) as $block) {
            $held[(int) $block->getPage()->getId()][] = $block;
        }

        return array_map(static fn (ProjectPage $page): array => [
            'path' => $page->getPath(),
            'title' => $page->getTitle(),
            'blocks' => array_map(static fn (ProjectBlock $block): array => ['type' => $block->getType(), 'values' => $block->getValues(), 'style' => $block->getStyle(), ...$block->marks()], $held[(int) $page->getId()] ?? []),
        ], $this->pages->of($project));
    }
}
