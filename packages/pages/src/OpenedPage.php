<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Pages\Controller\Admin\SiteController;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Repository\PageRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class OpenedPage implements PageEditor
{
    public function __construct(
        private PageRepository $pages,
        private Zones $zones,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function address(string $route, array $parameters): ?string
    {
        $path = match ($route) {
            PageController::ROOT => Page::ROOT,
            PageController::PAGE => '/'.$parameters['path'],
            default => null,
        };
        $page = null === $path ? null : $this->pages->published($path, $this->zones->current());

        return null === $page ? null : $this->urls->generate(SiteController::PAGE, ['id' => $page->getId()]);
    }
}
