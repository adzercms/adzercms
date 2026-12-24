<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Contracts\Ui\SiteMenu;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Repository\MenuEntryRepository;
use AdzerCMS\Pages\Type\Button;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class PageMenu implements SiteMenu
{
    private const PARAMETERS = '?';

    public function __construct(
        private MenuEntryRepository $entries,
        private Site $site,
        private RequestStack $requests,
        private Zones $zones,
    ) {
    }

    public function arrange(array $sections): array
    {
        return array_merge([], ...array_column($this->placed($sections), 'links'));
    }

    /**
     * @param array<string, SiteLink> $sections
     *
     * @return list<array{entry: ?MenuEntry, links: list<SiteLink>}>
     */
    public function placed(array $sections): array
    {
        $entries = $this->entries->ordered($this->zones->current());
        if ([] === $entries) {
            return array_map(static fn (SiteLink $link): array => ['entry' => null, 'links' => [$link]], array_values($sections));
        }
        $single = array_flip(array_filter(array_map(static fn (MenuEntry $entry): ?string => $entry->getSection(), $entries)));
        $current = $this->current($entries);

        return array_map(fn (MenuEntry $entry): array => ['entry' => $entry, 'links' => $this->links($entry, $sections, $single, $entry === $current)], $entries);
    }

    /**
     * @param array<string, SiteLink> $sections
     *
     * @return array<string, array<string, SiteLink>>
     */
    public static function groups(array $sections): array
    {
        $groups = [];
        foreach ($sections as $section => $link) {
            $route = strstr($section, self::PARAMETERS, true);
            if (false !== $route && !isset($sections[$route])) {
                $groups[$route][$section] = $link;
            }
        }

        return $groups;
    }

    /**
     * @param array<string, SiteLink> $sections
     * @param array<string, int>      $single
     *
     * @return list<SiteLink>
     */
    private function links(MenuEntry $entry, array $sections, array $single, bool $current): array
    {
        $page = $entry->getPage();
        $section = $entry->getSection();
        $icon = $entry->getIcon()?->value;
        if (null !== $section) {
            $link = $sections[$section] ?? null;

            return null === $link
                ? array_values(array_diff_key(self::groups($sections)[$section] ?? [], $single))
                : [new SiteLink($entry->getLabel() ?? $link->label, $link->url, $link->current, $link->external, $icon ?? $link->icon, $link->count)];
        }
        $address = $this->address($entry);
        if (null === $address) {
            return [];
        }

        return [new SiteLink(null === $page ? (string) $entry->getLabel() : $this->site->label($page), $address, $current, Button::external($address), $icon)];
    }

    /** @param list<MenuEntry> $entries */
    private function current(array $entries): ?MenuEntry
    {
        $request = $this->requests->getMainRequest();
        $opened = $request?->getBaseUrl().$request?->getPathInfo();
        $current = null;
        $longest = '';
        foreach ($entries as $entry) {
            $address = rawurldecode((string) $this->address($entry));
            if (\strlen($address) > \strlen($longest) && ($address === $opened || str_starts_with($opened, $address.'/'))) {
                [$current, $longest] = [$entry, $address];
            }
        }

        return $current;
    }

    private function address(MenuEntry $entry): ?string
    {
        $page = $entry->getPage();

        return match (true) {
            null === $page => $entry->getAddress(),
            $page->isPublished() => $this->site->url($page, UrlGeneratorInterface::ABSOLUTE_PATH),
            default => null,
        };
    }
}
