<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Contracts\Ui\SiteMenu;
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
        $entries = $this->entries->ordered();
        if ([] === $entries) {
            return array_map(static fn (SiteLink $link): array => ['entry' => null, 'links' => [$link]], array_values($sections));
        }
        $single = array_flip(array_filter(array_map(static fn (MenuEntry $entry): ?string => $entry->getSection(), $entries)));

        return array_map(fn (MenuEntry $entry): array => ['entry' => $entry, 'links' => $this->links($entry, $sections, $single)], $entries);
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
    private function links(MenuEntry $entry, array $sections, array $single): array
    {
        $page = $entry->getPage();
        $section = $entry->getSection();
        if (null !== $page) {
            $url = $this->site->url($page, UrlGeneratorInterface::ABSOLUTE_PATH);
            $request = $this->requests->getMainRequest();

            return $page->isPublished() ? [new SiteLink($this->site->label($page), $url, rawurldecode($url) === $request?->getBaseUrl().$request?->getPathInfo())] : [];
        }
        if (null !== $section) {
            return isset($sections[$section]) ? [$sections[$section]] : array_values(array_diff_key(self::groups($sections)[$section] ?? [], $single));
        }
        $address = (string) $entry->getAddress();

        return [new SiteLink((string) $entry->getLabel(), $address, external: Button::external($address))];
    }
}
