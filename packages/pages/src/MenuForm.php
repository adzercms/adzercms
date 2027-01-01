<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Core\Http\RouteKey;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\SiteNav;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Repository\MenuEntryRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use AdzerCMS\Pages\Type\Button;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\InputBag;

use function Symfony\Component\Translation\t;

final readonly class MenuForm
{
    public const TARGET = 'target';
    public const LABEL = 'label';
    public const ADDRESS = 'address';
    public const ICON = 'icon';
    public const LINK = 'link';

    private const PAGE = 'page:';
    private const SECTION = 'section:';

    public function __construct(
        private MenuEntryRepository $entries,
        private PageRepository $pages,
        private SiteNav $nav,
        private Site $site,
        private Zones $zones,
        private EntityManagerInterface $em,
        private GuardedSave $saves,
    ) {
    }

    public static function target(?MenuEntry $entry): string
    {
        $page = $entry?->getPage();
        $section = $entry?->getSection();

        return match (true) {
            null === $entry => '',
            null !== $page => self::PAGE.$page->getId(),
            null !== $section => self::SECTION.$section,
            default => self::LINK,
        };
    }

    /** @return array{pages: array<string, string>, sections: array<string, string>, groups: array<string, string>} */
    public function choices(?MenuEntry $entry, ?string $zone): array
    {
        $others = array_filter($this->entries->ordered($zone) ?: $this->initial($zone), static fn (MenuEntry $other): bool => $other !== $entry);
        $taken = array_map(self::target(...), $others);
        $choices = ['pages' => [], 'sections' => [], 'groups' => []];
        $pages = $this->routed($zone);
        foreach ($pages as $page) {
            $choices['pages'][self::PAGE.$page->getId()] = $this->site->title($page);
        }
        $sections = array_diff_key($this->sections($zone), $pages);
        foreach ($sections as $section => $link) {
            $choices['sections'][self::SECTION.$section] = $link->label;
        }
        foreach (PageMenu::groups($sections) as $route => $links) {
            $choices['groups'][self::SECTION.$route] = implode(MenuRows::SEPARATOR, array_column($links, 'label'));
        }

        return array_map(static fn (array $group): array => array_diff_key($group, array_flip($taken)), $choices);
    }

    /**
     * @param InputBag<string> $input
     *
     * @return MenuEntry|array<string, Refusal>
     */
    public function save(?MenuEntry $entry, InputBag $input, ?string $zone): MenuEntry|array
    {
        $save = fn (): MenuEntry|array => $this->write($entry, $input, $zone);

        return null === $entry ? $save() : StaleGuard::fields($this->saves->record($entry, static fn (): Stored => self::stored($entry), $save));
    }

    public static function stored(MenuEntry $entry): Stored
    {
        return new Stored('page_menu/'.$entry->getId(), [self::target($entry), $entry->getLabel(), $entry->getAddress(), $entry->getIcon()?->value]);
    }

    /**
     * @param InputBag<string> $input
     *
     * @return MenuEntry|array<string, Refusal>
     */
    private function write(?MenuEntry $entry, InputBag $input, ?string $zone): MenuEntry|array
    {
        $target = $input->getString(self::TARGET);
        $choices = $this->choices($entry, $zone);
        $label = trim($input->getString(self::LABEL));
        $long = mb_strlen($label) > Page::MENU ? new Refusal(t('pages.refusal.menu_link_label', ['limit' => Page::MENU])) : null;
        if (self::LINK === $target) {
            $address = trim($input->getString(self::ADDRESS));
            $refusals = array_filter([
                self::LABEL => '' === $label ? new Refusal(t('pages.refusal.menu_link_label', ['limit' => Page::MENU])) : $long,
                self::ADDRESS => !Button::valid($address) || (Anchor::linked($address) && Anchor::LEAD !== $address) || mb_strlen($address) > MenuEntry::ADDRESS ? new Refusal(t('pages.refusal.menu_link')) : null,
            ]);
            if ([] !== $refusals) {
                return $refusals;
            }
            $kept = $entry?->toLink($label, $address) ?? MenuEntry::ofLink($label, $address, $zone);
        } elseif (isset($choices['pages'][$target]) && ($page = $this->pages->find((int) substr($target, \strlen(self::PAGE)))) instanceof Page) {
            $kept = $entry?->toPage($page) ?? MenuEntry::ofPage($page);
        } elseif (isset($choices['sections'][$target]) || isset($choices['groups'][$target])) {
            $section = substr($target, \strlen(self::SECTION));
            $own = isset($choices['sections'][$target]) && '' !== $label ? $label : null;
            if (null !== $own && null !== $long) {
                return [self::LABEL => $long];
            }
            $kept = $entry?->toSection($section, $own) ?? MenuEntry::ofSection($section, $own, $zone);
        } else {
            return [self::TARGET => new Refusal(t('pages.refusal.menu_target'))];
        }
        $kept->mark(isset($choices['groups'][$target]) ? null : MenuIcon::tryFrom($input->getString(self::ICON)));

        if (null === $entry) {
            $this->placed([$kept], $zone);
        }
        $this->em->flush();

        return $kept;
    }

    /** @param list<int> $moved */
    public function arrange(array $moved, ?string $zone): void
    {
        Order::place($this->entries->ordered($zone), $moved);
        $this->em->flush();
    }

    public function drop(MenuEntry $entry): void
    {
        $this->em->remove($entry);
        $this->em->flush();
    }

    /** @param list<Page> $pages */
    public function append(array $pages, ?string $zone): void
    {
        $this->placed(array_map(MenuEntry::ofPage(...), $pages), $zone);
    }

    public function settle(?string $zone): void
    {
        $this->placed([], $zone);
        $this->em->flush();
    }

    /** @param list<MenuEntry> $entries */
    private function placed(array $entries, ?string $zone): void
    {
        $count = $this->entries->count(['zone' => (string) $zone]);
        foreach (0 === $count ? [...$this->initial($zone), ...$entries] : $entries as $entry) {
            $entry->place(++$count);
            $this->em->persist($entry);
        }
    }

    /** @return list<MenuEntry> */
    private function initial(?string $zone): array
    {
        $sections = $this->sections($zone);
        $pages = $this->routed($zone);
        $grouped = [];
        foreach (PageMenu::groups(array_diff_key($sections, $pages)) as $route => $links) {
            $grouped += array_fill_keys(array_keys($links), $route);
        }
        $entries = [];
        foreach (array_keys($sections) as $section) {
            $target = $grouped[$section] ?? $section;
            $entries[$target] ??= isset($pages[$section]) ? MenuEntry::ofPage($pages[$section]) : MenuEntry::ofSection($target, zone: $zone);
        }

        return array_values($entries);
    }

    /** @return array<string, SiteLink> */
    private function sections(?string $zone): array
    {
        return $this->zones->within($zone, $this->nav->sections(...));
    }

    /** @return array<string, Page> */
    private function routed(?string $zone): array
    {
        $pages = [];
        foreach ($this->pages->ordered($zone) as $page) {
            $pages[Page::ROOT === $page->getPath() ? PageController::ROOT : RouteKey::of(PageController::PAGE, ['path' => substr($page->getPath(), 1)])] = $page;
        }

        return $pages;
    }
}
