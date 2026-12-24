<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\PageTexts;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page as SettingPage;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Entity\SourceChange;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\AppIcons;
use AdzerCMS\Core\Site\Hosts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class Indexing implements Owner
{
    public const NAME = 'seo.indexing';
    public const CLOSED = 'seo.closed_agents';
    public const ROBOTS = 'robots';
    public const SITEMAP = 'sitemap';

    private const OPEN = ['setting_image', Brand::CARD, AppIcons::ROUTE, self::ROBOTS, self::SITEMAP, IndexNow::KEY];
    private const TRACKING = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'yclid', 'gclid', 'fbclid'];
    private const NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const HEAD = '_page_head';

    private ?PageTexts $texts;

    /** @param iterable<PageTexts> $texts */
    public function __construct(
        private EntityManagerInterface $em,
        private PageMap $pages,
        private Settings $settings,
        private RequestStack $requests,
        private RouterInterface $router,
        private Hosts $hosts,
        private ZonePages $zones,
        #[AutowireIterator(PageTexts::class)]
        iterable $texts,
    ) {
        $this->texts = [...$texts][0] ?? null;
    }

    public function settingFields(): array
    {
        return [
            new Field(self::NAME, t('core.setting.indexing'), Type::Toggle, page: SettingPage::General),
            new Field(self::CLOSED, t('core.setting.closed_agents'), Type::Lines, page: SettingPage::General),
        ];
    }

    public function enabled(): bool
    {
        return $this->settings->on(self::NAME);
    }

    public function on(): bool
    {
        return $this->enabled() && $this->hosts->serves(Hosts::SITE, $this->router->getContext()->getHost());
    }

    #[AsTwigFunction('page_head')]
    public function head(): Head
    {
        $request = $this->requests->getCurrentRequest() ?? throw new \LogicException('the page head needs a request');
        $head = $request->attributes->get(self::HEAD);
        if (!$head instanceof Head) {
            $head = $this->read($request);
            $request->attributes->set(self::HEAD, $head);
        }

        return $head;
    }

    private function read(Request $request): Head
    {
        $route = (string) $request->attributes->get('_route');
        if ('' === $route) {
            return new Head(null, $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo(), false);
        }
        $parameters = (array) $request->attributes->get('_route_params');
        $page = $this->pages->of($route, $parameters);
        $text = null === $page ? null : $this->texts?->of($page);

        return new Head(
            $page,
            null === $page ? $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL) : $this->pages->url($page),
            $this->on(),
            $text?->title,
            $text?->description,
            null === $page ? [] : $this->zones->of($page),
        );
    }

    public function robots(): string
    {
        if (!$this->on()) {
            return "User-agent: *\nDisallow: /\n";
        }

        $lines = ['User-agent: *'];
        foreach ($this->service() as $prefix) {
            $lines[] = 'Disallow: '.$prefix;
        }
        $lines[] = 'Clean-param: '.implode('&', self::TRACKING);
        $lines[] = '';
        $closed = $this->settings->lines(self::CLOSED);
        if ([] !== $closed) {
            array_push($lines, ...array_map(static fn (string $agent): string => 'User-agent: '.$agent, $closed));
            $lines[] = 'Disallow: /';
            $lines[] = '';
        }
        $lines[] = 'Sitemap: '.$this->router->generate(self::SITEMAP, referenceType: UrlGeneratorInterface::ABSOLUTE_URL);

        return implode("\n", $lines)."\n";
    }

    public function sitemap(): string
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'urlset', self::NAMESPACE);
        $pages = $this->pages->all();
        $sources = array_map(fn (Page $page): array => PageMap::sources($this->em, $page), $pages);
        $moments = [];
        foreach ($this->em->getRepository(SourceChange::class)->findBy(['source' => array_values(array_unique(array_merge(...$sources)))]) as $change) {
            $moments[$change->getSource()] = $change->getMoment();
        }
        foreach ($pages as $index => $page) {
            $xml->startElement('url');
            $xml->writeElement('loc', $this->pages->url($page));
            $moment = max([null, ...array_map(static fn (string $source): ?\DateTimeImmutable => $moments[$source] ?? null, $sources[$index])]);
            if (null !== $moment) {
                $xml->writeElement('lastmod', $moment->format(\DATE_ATOM));
            }
            $xml->endElement();
        }
        $xml->endElement();

        return $xml->outputMemory();
    }

    /** @return list<string> */
    private function service(): array
    {
        $open = [...$this->pages->routes(), ...self::OPEN];
        $paths = array_map($this->pages->path(...), $this->pages->all());
        $host = $this->router->getContext()->getHost();

        $prefixes = [];
        foreach ($this->router->getRouteCollection() as $name => $route) {
            $prefix = explode('{', $route->getPath(), 2)[0];
            $role = $route->getDefault(Hosts::ROLE);
            if ($this->hosts->serves(\is_string($role) ? $role : null, $host) && !\in_array($name, $open, true) && !array_any($paths, static fn (string $path): bool => str_starts_with($path, $prefix))) {
                $prefixes[] = $prefix;
            }
        }
        sort($prefixes);

        $kept = [];
        foreach ($prefixes as $prefix) {
            if (!array_any($kept, static fn (string $shorter): bool => str_starts_with($prefix, $shorter))) {
                $kept[] = $prefix;
            }
        }

        return $kept;
    }
}
