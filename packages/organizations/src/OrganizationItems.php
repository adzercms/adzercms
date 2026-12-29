<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuGroup;
use AdzerCMS\Contracts\Ui\MenuItem;

use function Symfony\Component\Translation\t;

final readonly class OrganizationItems implements Menu
{
    public function items(Area $area): array
    {
        return Area::Admin === $area ? [new MenuItem('admin_organizations', t('organizations.menu.organizations'), 105, group: MenuGroup::Clients)] : [];
    }
}
