<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Seo;

final readonly class PageSet
{
    /**
     * @param \Closure(): list<Page>                 $all
     * @param \Closure(array<string, string>): ?Page $find
     * @param list<string>                           $routes
     * @param list<class-string>                     $sources
     */
    public function __construct(
        public string $route,
        public \Closure $all,
        public \Closure $find,
        public array $routes = [],
        public array $sources = [],
    ) {
    }
}
