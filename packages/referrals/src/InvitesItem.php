<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Referrals\Controller\InvitesController;

use function Symfony\Component\Translation\t;

final readonly class InvitesItem implements Menu
{
    private const int WEIGHT = 850;

    public function __construct(private Program $program)
    {
    }

    public function items(Area $area): array
    {
        return Area::Cabinet === $area && $this->program->open() ? [new MenuItem(InvitesController::PAGE, t('referrals.title'), self::WEIGHT, group: t('core.menu.record'))] : [];
    }
}
