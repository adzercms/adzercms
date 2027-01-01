<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Ui\AdminSection;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;

use function Symfony\Component\Translation\t;

final readonly class OrganizationItems implements Menu
{
    public function items(Area $area): array
    {
        return Area::Admin === $area ? [
            new MenuItem('admin_organizations', t('organizations.menu.organizations'), 60, icon: 'building'),
            new MenuItem('admin_organizations_operator', t('organizations.menu.operator'), 61, icon: 'building', section: AdminSection::Organizations),
        ] : [];
    }
}
