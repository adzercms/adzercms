<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Extensions\Controller\AuthorController;
use AdzerCMS\Extensions\Repository\ExtensionRepository;

use function Symfony\Component\Translation\t;

final readonly class ExtensionsItems implements Menu
{
    public function __construct(private ExtensionRepository $extensions)
    {
    }

    public function items(Area $area): array
    {
        return Area::Admin === $area
            ? [new MenuItem('admin_extensions', t('extensions.menu'), 910, ['admin_extension'], count: $this->extensions->count(['decision' => Decision::Pending]), icon: 'puzzle')]
            : [new MenuItem(AuthorController::LIST, t('extensions.mine.menu'), 500, [AuthorController::LIST], icon: 'puzzle')];
    }
}
