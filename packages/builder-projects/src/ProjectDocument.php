<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Builder\Document;
use AdzerCMS\Builder\ProjectLimits;
use AdzerCMS\BuilderProjects\Controller\ProjectController;
use AdzerCMS\BuilderProjects\Controller\ProjectEditorController;
use AdzerCMS\BuilderProjects\Entity\ProjectBlock;
use AdzerCMS\BuilderProjects\Entity\ProjectPage;
use AdzerCMS\BuilderProjects\Entity\ProjectSavedBlock;
use AdzerCMS\BuilderProjects\Repository\ProjectBlockRepository;
use AdzerCMS\BuilderProjects\Repository\ProjectPageRepository;
use AdzerCMS\BuilderProjects\Repository\ProjectSavedBlockRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\PhotoAlbum;
use AdzerCMS\Pages\Site;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ProjectDocument implements Document
{
    public function __construct(
        private ProjectPage $page,
        private ProjectPageRepository $pages,
        private ProjectBlockRepository $blocks,
        private ProjectSavedBlockRepository $saved,
        private PhotoAlbum $album,
        private Projects $projects,
        private Site $site,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function title(): string
    {
        return $this->page->getTitle();
    }

    public function settings(): array
    {
        return [Projects::TITLE => $this->page->getTitle(), Projects::PATH => $this->page->getPath()];
    }

    public function fields(): string
    {
        return '@BuilderProjects/cabinet/_page_fields.html.twig';
    }

    public function change(array $settings): array
    {
        return $this->projects->change($this->page, $settings);
    }

    public function blocks(): array
    {
        return $this->blocks->of($this->page);
    }

    public function block(string $type): BlockRecord
    {
        return new ProjectBlock($this->page, $type);
    }

    public function saved(): array
    {
        return $this->saved->of($this->page->getProject());
    }

    public function keep(string $name, string $type, array $values): ProjectSavedBlock
    {
        return new ProjectSavedBlock($this->page->getProject(), $name, $type, $values);
    }

    public function album(): Album
    {
        return $this->album;
    }

    public function sizeRefusal(array $blocks): ?Refusal
    {
        $project = $this->number();

        return ProjectLimits::size([
            ...$this->blocks->others($this->page),
            ...$this->saved->held([$project])[$project] ?? [],
            ...array_map(static fn (array $block): array => ['values' => $block[0], 'style' => $block[1]], $blocks),
        ]);
    }

    public function picturesRefusal(int $added): ?Refusal
    {
        return ProjectLimits::pictures(\count($this->album->listed()) + $added);
    }

    public function touch(): void
    {
        $this->page->getProject()->touch();
    }

    public function view(): array
    {
        return $this->site->sheet($this->page->getTitle(), $this->blocks(), $this->album, true);
    }

    public function show(callable $render): mixed
    {
        return $render();
    }

    public function menu(): array
    {
        return array_map(fn (ProjectPage $page): SiteLink => new SiteLink(
            $page->getTitle(),
            $this->urls->generate(ProjectEditorController::EDITOR, ['project' => $this->number(), 'id' => (int) $page->getId()]),
            $page === $this->page,
        ), $this->pages->of($this->page->getProject()));
    }

    public function route(): array
    {
        return [ProjectEditorController::EDITOR, ['project' => $this->number(), 'id' => (int) $this->page->getId()]];
    }

    public function exit(): array
    {
        return [ProjectController::PROJECT, ['id' => $this->number()]];
    }

    public function picture(): array
    {
        return [ProjectController::PICTURE, ['id' => $this->number()]];
    }

    private function number(): int
    {
        return (int) $this->page->getProject()->getId();
    }
}
