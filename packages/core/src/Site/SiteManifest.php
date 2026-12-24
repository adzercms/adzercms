<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Setting\Brand;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class SiteManifest implements Fragment
{
    public const ROUTE = 'site_manifest';

    private const LINKS = '@Core/site/manifest.html.twig';
    private const DISPLAY = 'standalone';
    private const ICONS = [AppIcon::Small, AppIcon::Large, AppIcon::Masked];

    public function __construct(
        private Brand $brand,
        private AppIcons $icons,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function place(): string
    {
        return self::HEAD;
    }

    public function fragment(?int $subject): ?array
    {
        return Hosts::SITE === $this->requests->getMainRequest()?->attributes->get(Hosts::ROLE)
            ? ['template' => self::LINKS, 'context' => ['manifest' => $this->urls->generate(self::ROUTE), 'icon' => $this->icons->address(AppIcon::Apple)]]
            : null;
    }

    /** @return array<string, mixed> */
    public function members(Request $request): array
    {
        $home = $request->getBaseUrl().'/';

        return array_filter([
            'id' => $home,
            'name' => $this->brand->title(),
            'lang' => $request->getLocale(),
            'start_url' => $home,
            'scope' => $home,
            'display' => self::DISPLAY,
            'theme_color' => $this->brand->color(),
            'icons' => null === $this->icons->version() ? null : array_map($this->icon(...), self::ICONS),
        ], static fn (string|array|null $member): bool => null !== $member);
    }

    /** @return array<string, string|null> */
    private function icon(AppIcon $icon): array
    {
        return [
            'src' => $this->icons->address($icon),
            'sizes' => \sprintf('%1$dx%1$d', $icon->side()),
            'type' => 'image/png',
            'purpose' => $icon->masked() ? 'maskable' : 'any',
        ];
    }
}
