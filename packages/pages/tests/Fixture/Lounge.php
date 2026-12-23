<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests\Fixture;

use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteSections;
use AdzerCMS\Pages\Controller\Admin\SiteController;

use function Symfony\Component\Translation\t;

final class Lounge implements SiteSections
{
    public const ROUTE = SiteController::LIST;
    public const LABEL = 'Lounge';
    public const HALL = SiteController::PAGE;
    public const HALLS = ['Hall 1', 'Hall 2'];

    public function sections(): array
    {
        return [new MenuItem(self::ROUTE, t(self::LABEL), 100), ...array_map(
            static fn (string $hall, int $at): MenuItem => new MenuItem(self::HALL, t($hall), 100, parameters: ['id' => $at + 1]),
            self::HALLS,
            array_keys(self::HALLS),
        )];
    }
}
