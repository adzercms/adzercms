<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Controller\SiteEditorController;
use AdzerCMS\Builder\Entity\SavedBlock;
use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Controller\Admin\SiteController;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\PageForm;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Site;

final readonly class SiteDocument implements Document
{
    public function __construct(
        private Page $page,
        private PageBlockRepository $blocks,
        private SavedBlockRepository $saved,
        private Pictures $pictures,
        private Site $site,
        private PageForm $form,
        private Language $language,
    ) {
    }

    public function title(): string
    {
        return $this->page->getTitle();
    }

    public function settings(): array
    {
        return $this->form->settings($this->page);
    }

    public function fields(): string
    {
        return '@Pages/admin/_fields.html.twig';
    }

    public function change(array $settings): array
    {
        return $this->form->change($this->page, $settings);
    }

    public function blocks(): array
    {
        return $this->blocks->of($this->page);
    }

    public function block(string $type): BlockRecord
    {
        return new PageBlock($this->page, $type);
    }

    public function saved(): array
    {
        return $this->saved->ordered();
    }

    public function keep(string $name, string $type, array $values): SavedBlock
    {
        return new SavedBlock($name, $type, $values);
    }

    public function album(): Album
    {
        return $this->pictures;
    }

    public function sizeRefusal(array $blocks): ?Refusal
    {
        return null;
    }

    public function picturesRefusal(int $added): ?Refusal
    {
        return null;
    }

    public function touch(): void
    {
    }

    public function view(): array
    {
        return $this->site->view($this->page, true);
    }

    public function show(callable $render): mixed
    {
        return $this->language->within($this->page->getZone(), $render);
    }

    public function menu(): ?array
    {
        return null;
    }

    public function route(): array
    {
        return [SiteEditorController::EDITOR, ['id' => (int) $this->page->getId()]];
    }

    public function exit(): array
    {
        return [SiteController::PAGE, ['id' => (int) $this->page->getId()]];
    }

    public function picture(): array
    {
        return [PageController::PICTURE, []];
    }
}
