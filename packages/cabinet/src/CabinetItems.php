<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Ui\Fragments;
use AdzerCMS\Core\Ui\Landings;
use AdzerCMS\Core\Ui\PageTabs;
use Symfony\Bundle\SecurityBundle\Security;

use function Symfony\Component\Translation\t;

final readonly class CabinetItems implements Menu
{
    private const LOGOUT = '_logout_main';

    public function __construct(
        private PageTabs $pages,
        private Fragments $fragments,
        private Security $security,
        private Embedded $session,
        private Landings $landings,
    ) {
    }

    public function items(Area $area): array
    {
        if (Area::Cabinet !== $area) {
            return [];
        }

        $tabs = $this->pages->of(Tabs::CABINET_HOME, null);
        $home = $this->security->getUser() instanceof User && ([] !== $tabs || $this->fragments->declares(Fragment::CABINET_HOME));

        return [
            // ACMS-UI-0258
            ...$home ? [new MenuItem(
                'cabinet_account',
                t('cabinet.menu.home'),
                0,
                array_merge(...array_values(array_map(static fn (array $entry): array => $entry['tab']->routes, $tabs))),
                icon: $this->landings->lead() ? null : 'home',
            )] : [],
            new MenuItem('cabinet_profile', t('cabinet.menu.profile'), 900, ['cabinet_profile'], icon: 'user'),
            ...$this->session->embedded() ? [] : [new MenuItem(self::LOGOUT, t('cabinet.menu.logout'), 1000)],
        ];
    }
}
