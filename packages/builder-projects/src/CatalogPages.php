<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\BuilderProjects\Controller\CatalogController;
use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectVersion;
use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;

use function Symfony\Component\Translation\t;

final readonly class CatalogPages implements Pages
{
    public function pages(): array
    {
        return [new Page(CatalogController::CATALOG, t('builderprojects.catalog.title'), sources: [Project::class, ProjectVersion::class])];
    }
}
