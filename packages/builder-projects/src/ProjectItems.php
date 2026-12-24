<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\BuilderProjects\Controller\CatalogController;
use AdzerCMS\BuilderProjects\Controller\ProjectController;
use AdzerCMS\BuilderProjects\Controller\TemplateController;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteSections;

use function Symfony\Component\Translation\t;

final readonly class ProjectItems implements Menu, SiteSections
{
    private const CATALOG = 300;

    public function items(Area $area): array
    {
        return match ($area) {
            Area::Cabinet => [new MenuItem(ProjectController::LIST, t('builderprojects.projects.menu'), 450, [ProjectController::PROJECT])],
            Area::Admin => [new MenuItem(TemplateController::LIST, t('builderprojects.templates.menu'), 610, [TemplateController::RECORD])],
        };
    }

    public function sections(): array
    {
        return [new MenuItem(CatalogController::CATALOG, t('builderprojects.catalog.menu'), self::CATALOG)];
    }
}
