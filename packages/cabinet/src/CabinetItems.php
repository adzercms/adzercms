<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet;

use AdzerCMS\Cabinet\Controller\NoticeController;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Inbox;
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
        private Inbox $inbox,
        private Landings $landings,
    ) {
    }

    public function items(Area $area): array
    {
        if (Area::Cabinet !== $area) {
            return [];
        }

        $user = $this->security->getUser();
        $home = $user instanceof User && ($this->fragments->declares(Fragment::CABINET_HOME) || [] !== $this->pages->of(Tabs::CABINET_HOME, $user->getId()));
        $record = t('core.menu.record');

        return [
            // ACMS-UI-0243
            ...$home ? [$this->landings->lead()
                ? new MenuItem('cabinet_account', t('cabinet.menu.home'), 870, group: $record)
                : new MenuItem('cabinet_account', t('cabinet.menu.home'), 0, icon: 'home')] : [],
            ...$user instanceof User ? [new MenuItem(NoticeController::LIST, t('cabinet.menu.notices'), 890, [], $record, $this->inbox->unread($user))] : [],
            new MenuItem('cabinet_profile', t('cabinet.menu.profile'), 900, ['cabinet_profile'], $record, icon: 'user'),
            ...$this->session->embedded() ? [] : [new MenuItem(self::LOGOUT, t('cabinet.menu.logout'), 1000, [], $record)],
        ];
    }
}
