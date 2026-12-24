<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * @phpstan-type Link array{name: string, url: string}
 */
final readonly class Breadcrumbs
{
    public function __construct(
        private Brand $brand,
        private Hosts $hosts,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param list<Link> $links
     *
     * @return non-empty-list<Link>
     */
    public function trail(array $links): array
    {
        $current = $this->urls->getContext();
        $home = ['name' => $this->brand->title(), 'url' => Hosts::url($this->hosts->target(Hosts::SITE, $current) ?? $current, Home::PATH)];

        return [$home, ...array_values(array_filter($links, static fn (array $link): bool => $link['url'] !== $home['url']))];
    }

    /**
     * @param non-empty-list<Link> $trail
     *
     * @return non-empty-list<array<string, mixed>>
     */
    #[AsTwigFunction('trail_schema')]
    public function schema(array $trail): array
    {
        if (\count($trail) > 1) {
            return [[
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(
                    static fn (array $link, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $link['name'], 'item' => $link['url']],
                    $trail,
                    array_keys($trail),
                ),
            ]];
        }

        [['name' => $name, 'url' => $url]] = $trail;
        $organization = ['@id' => $url.'#organization'];

        return [
            ['@type' => 'WebSite', '@id' => $url.'#website', 'name' => $name, 'url' => $url, 'publisher' => $organization],
            array_filter(['@type' => 'Organization', ...$organization, 'name' => $name, 'url' => $url, 'logo' => $this->brand->logo()]),
        ];
    }
}
