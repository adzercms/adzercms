<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Fragments;
use AdzerCMS\Core\Ui\Landings;
use AdzerCMS\Core\Ui\PageTabs;
use Symfony\Bundle\SecurityBundle\Security;

use function Symfony\Component\Translation\t;

final readonly class CabinetItems implements Menu
{
    public function __construct(
        private PageTabs $pages,
        private Fragments $fragments,
        private Security $security,
        private Landings $landings,
    ) {
    }

    public function items(Area $area): array
    {
        if (Area::Cabinet !== $area) {
            return [];
        }

        $home = $this->security->getUser() instanceof User && ([] !== $this->pages->of(Tabs::CABINET_HOME, null) || $this->fragments->declares(Fragment::CABINET_HOME));
        $led = $this->landings->lead();

        return [
            // ACMS-UI-0258
            ...$home ? [new MenuItem(
                'cabinet_account',
                t('cabinet.menu.home'),
                0,
                $this->pages->routes(Tabs::CABINET_HOME),
                icon: $led ? 'layers' : 'home',
                bar: !$led,
            )] : [],
            new MenuItem('cabinet_profile', t('cabinet.menu.profile'), 950, ['cabinet_profile'], icon: 'user', bar: true),
        ];
    }
}
