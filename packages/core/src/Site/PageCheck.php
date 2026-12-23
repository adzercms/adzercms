<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class PageCheck
{
    private const HOME = '/';

    public function __construct(
        #[Autowire(service: 'kernel')]
        private HttpKernelInterface $kernel,
        private PageMap $pages,
        private Entries $entries,
        private Hosts $hosts,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** @return array<string, string> */
    public function failing(): array
    {
        $context = $this->urls->getContext();
        $home = [self::HOME => Hosts::url($this->hosts->target(Hosts::SITE, $context) ?? $context, '/')];
        $failing = array_filter($home, $this->fails(...));

        return $failing + array_filter(array_diff($this->listed(), $home), $this->fails(...));
    }

    private function fails(string $url): bool
    {
        try {
            return $this->kernel->handle(Request::create($url))->isServerError();
        } catch (\Throwable) {
            return true;
        }
    }

    /** @return array<string, string> */
    private function listed(): array
    {
        $urls = [CabinetEntry::Login->route() => $this->entries->url(CabinetEntry::Login, absolute: true)];
        foreach ($this->pages->all() as $page) {
            $urls[$page->route] ??= $this->pages->url($page);
        }

        return array_unique(array_filter($urls));
    }
}
