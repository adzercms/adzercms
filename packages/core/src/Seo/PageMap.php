<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Core\Site\Home;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class PageMap
{
    /** @param iterable<Pages> $declarations */
    public function __construct(
        #[AutowireIterator(Pages::class)]
        private iterable $declarations,
        private UrlGeneratorInterface $urls,
        private Home $home,
    ) {
    }

    /** @return list<Page> */
    public function all(): array
    {
        $pages = array_merge(...array_map(static fn (Page|PageSet $declared): array => $declared instanceof PageSet ? ($declared->all)() : [$declared], $this->declared()));
        $home = $this->home();

        return null === $home ? $pages : array_values(array_filter($pages, fn (Page $page): bool => $page->route === $home->route || [] !== $page->parameters || $this->path($page) !== $this->path($home)));
    }

    public function home(): ?Page
    {
        $route = $this->home->route();

        return null === $route ? null : array_find($this->single(), static fn (Page $page): bool => $page->route === $route);
    }

    /** @return list<Page> */
    public function single(): array
    {
        return array_values(array_filter($this->declared(), static fn (Page|PageSet $declared): bool => $declared instanceof Page && [] === $declared->parameters));
    }

    /** @param array<string, mixed> $parameters */
    public function of(string $route, array $parameters = []): ?Page
    {
        $values = array_map(strval(...), array_filter($parameters, is_scalar(...)));
        foreach ($this->declared() as $declared) {
            $page = match (true) {
                !self::serves($declared, $route) => null,
                $declared instanceof PageSet => ($declared->find)($values),
                default => self::find([$declared], $route, $parameters),
            };
            if (null !== $page) {
                return $page;
            }
        }

        return null;
    }

    /**
     * @param list<Page>           $pages
     * @param array<string, mixed> $parameters
     */
    public static function find(array $pages, string $route, array $parameters): ?Page
    {
        return array_find($pages, static fn (Page $page): bool => self::serves($page, $route) && array_intersect_key($parameters, $page->parameters) == $page->parameters);
    }

    /** @return list<string> */
    public function routes(): array
    {
        return array_merge(...array_map(static fn (Page|PageSet $declared): array => [$declared->route, ...$declared->routes], $this->declared()));
    }

    /** @return list<string> */
    public function tracked(EntityManagerInterface $em): array
    {
        return array_merge(...array_map(static fn (Page|PageSet $declared): array => self::sources($em, $declared), $this->declared()));
    }

    public function path(Page $page): string
    {
        return $this->urls->generate($page->route, $page->parameters);
    }

    public function url(Page $page): string
    {
        return $this->urls->generate($page->route, $page->parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @return list<string> */
    public static function sources(EntityManagerInterface $em, Page|PageSet $declared): array
    {
        return array_map(static fn (string $source): string => $em->getClassMetadata($source)->getTableName(), $declared->sources);
    }

    private static function serves(Page|PageSet $declared, string $route): bool
    {
        return $route === $declared->route || \in_array($route, $declared->routes, true);
    }

    /** @return list<Page|PageSet> */
    private function declared(): array
    {
        $all = [];
        foreach ($this->declarations as $declaration) {
            array_push($all, ...$declaration->pages());
        }

        return $all;
    }
}
