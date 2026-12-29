<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuGroup;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Support\Controller\Admin\KnowledgeController;
use AdzerCMS\Support\Controller\HelpController;
use AdzerCMS\Support\Help\Help;
use Symfony\Bundle\SecurityBundle\Security;

use function Symfony\Component\Translation\t;

final readonly class SupportItems implements Menu
{
    private const KNOWLEDGE = 560;

    public function __construct(
        private Tickets $tickets,
        private Help $help,
        private Security $security,
    ) {
    }

    public function items(Area $area): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return [];
        }

        if (Area::Admin === $area) {
            return [
                new MenuItem('support_tickets', t('support.menu.tickets'), 300, ['support_'], MenuGroup::Clients, count: $this->tickets->waiting(null)),
                new MenuItem(KnowledgeController::LIST, t('support.knowledge.menu'), self::KNOWLEDGE, [KnowledgeController::LIST], MenuGroup::Site),
            ];
        }

        $record = t('core.menu.record');

        return [
            new MenuItem('support_tickets', t('support.menu.tickets'), 860, ['support_'], $record, $this->tickets->waiting($user), icon: 'chat'),
            ...$this->help->enabled() ? [new MenuItem(HelpController::WINDOW, t('support.menu.help'), 870, [], $record, dialog: true)] : [],
        ];
    }
}
