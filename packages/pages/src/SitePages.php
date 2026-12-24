<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Seo\Page as SeoPage;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Repository\PageRepository;

use function Symfony\Component\Translation\t;

final readonly class SitePages implements Pages
{
    public function __construct(
        private PageRepository $pages,
        private PageBlockRepository $blocks,
        private Blocks $types,
        private Zones $zones,
    ) {
    }

    public function pages(): array
    {
        return [new PageSet(
            PageController::PAGE,
            fn (): array => $this->listed($this->pages->site($this->zones->current()), $this->blocks->types()),
            function (array $parameters): ?SeoPage {
                $page = $this->pages->listed('/'.($parameters['path'] ?? ''), $this->zones->current());

                return null === $page ? null : $this->listed([$page], $this->blocks->types($page))[0];
            },
            [PageController::ROOT],
            $this->sources(array_keys($this->types->all())),
        )];
    }

    /**
     * @param list<Page>               $pages
     * @param array<int, list<string>> $types
     *
     * @return list<SeoPage>
     */
    private function listed(array $pages, array $types): array
    {
        return array_map(function (Page $page) use ($types): SeoPage {
            $root = Page::ROOT === $page->getPath();

            return new SeoPage(
                $root ? PageController::ROOT : PageController::PAGE,
                t('pages.page.title', ['title' => $page->getTitle()]),
                sources: $this->sources($types[(int) $page->getId()] ?? []),
                parameters: $root ? [] : ['path' => substr($page->getPath(), 1)],
            );
        }, $pages);
    }

    /**
     * @param list<string> $types
     *
     * @return list<class-string>
     */
    private function sources(array $types): array
    {
        return array_values(array_unique(array_merge([Page::class, PageBlock::class], ...array_map(fn (string $type): array => $this->types->find($type)?->sources() ?? [], $types))));
    }
}
