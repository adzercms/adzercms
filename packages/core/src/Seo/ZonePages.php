<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;

final readonly class ZonePages
{
    private const string MAIN = 'x-default';

    public function __construct(private Hosts $hosts, private Zones $zones, private Language $language, private PageMap $pages)
    {
    }

    /** @return array<string, string> */
    public function of(Page $page): array
    {
        $addresses = [];
        foreach ([null, ...$this->hosts->zones()] as $zone) {
            $addresses[(string) $zone] = $this->address($page, $zone);
        }
        if (\count(array_filter($addresses)) < 2) {
            return [];
        }

        return array_filter([
            ...array_map(static fn (?string $zone): ?string => $addresses[(string) $zone], $this->language->zones()),
            self::MAIN => $addresses[''],
        ]);
    }

    private function address(Page $page, ?string $zone): ?string
    {
        $own = $zone === $this->zones->current();

        return $this->zones->within($zone, function () use ($page, $own): ?string {
            $found = $own ? $page : $this->pages->of($page->route, $page->parameters);

            return null === $found ? null : $this->pages->url($found);
        });
    }
}
