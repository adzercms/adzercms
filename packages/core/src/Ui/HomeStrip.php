<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

// ACMS-UI-0258
final readonly class HomeStrip
{
    public function __construct(
        private PageTabs $pages,
        private Entries $entries,
        private UrlGeneratorInterface $urls,
        private Security $security,
    ) {
    }

    /**
     * @param array<string, array{tab: Tab, owner: Tabs}>|null $tabs
     *
     * @return list<array{label: TranslatableInterface, count: ?int, href: string, active: bool}>
     */
    #[AsTwigFunction('home_tabs')]
    public function of(?string $active, ?array $tabs = null): array
    {
        $user = $this->security->getUser();
        $strip = [];
        foreach ($tabs ?? ($user instanceof User ? $this->pages->of(Tabs::CABINET_HOME, $user->getId()) : []) as $key => ['tab' => $tab]) {
            $href = null === $tab->route ? $this->entries->url(CabinetEntry::Home, ['tab' => $key]) : $this->urls->generate($tab->route);
            if (null !== $href) {
                $strip[] = ['label' => $tab->label, 'count' => $tab->count, 'href' => $href, 'active' => $key === $active];
            }
        }

        return $strip;
    }
}
