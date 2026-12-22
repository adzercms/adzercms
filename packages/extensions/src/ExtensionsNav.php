<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions;

use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteSections;
use AdzerCMS\Extensions\Controller\CatalogController;

use function Symfony\Component\Translation\t;

final readonly class ExtensionsNav implements SiteSections
{
    private const WEIGHT = 300;

    public function sections(): array
    {
        return [new MenuItem(CatalogController::PAGE, t('extensions.menu'), self::WEIGHT, [CatalogController::GUIDE])];
    }
}
