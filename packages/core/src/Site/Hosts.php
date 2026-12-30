<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Core\Account\Hostname;
use AdzerCMS\Core\Ui\Back;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ExceptionInterface as Unmatched;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

final readonly class Hosts
{
    public const ROLE = '_host';
    public const SITE = 'site';
    public const SHARED = 'shared';
    public const ADMIN = 'admin';
    public const PARAMETER = '_hosts';
    public const SERVED = '_served_host';
    public const ZONE = 16;

    private const ADMIN_PATH = '#^/admin(/|$)#';
    private const PAIR = '/^([a-z][a-z0-9-]*)=(https?:\/\/.+)$/D';
    private const SEPARATOR = '/\s*+,\s*+/';
    private const DOMAIN_LABELS = 2;

    private ?RequestContext $site;
    private RequestContext $default;

    /** @var array<string, RequestContext> */
    private array $zones;

    public function __construct(
        #[Autowire('%env(default::SITE_URI)%')] ?string $site,
        #[Autowire('%env(DEFAULT_URI)%')] string $default,
        #[Autowire('%env(default::SITE_ZONES)%')] ?string $zones = null,
    ) {
        $this->site = null === $site || '' === $site ? null : RequestContext::fromUri($site);
        $this->default = RequestContext::fromUri($default);
        $this->zones = array_map(RequestContext::fromUri(...), self::addresses($zones));
    }

    /** @return array<string, string> */
    public static function addresses(?string $zones): array
    {
        $addresses = [];
        foreach (preg_split(self::SEPARATOR, trim((string) $zones), flags: \PREG_SPLIT_NO_EMPTY) ?: [] as $pair) {
            if (1 !== preg_match(self::PAIR, $pair, $zone) || \strlen($zone[1]) > self::ZONE || isset($addresses[$zone[1]])) {
                throw new \LogicException(\sprintf('SITE_ZONES is a list of key=address pairs, each key once and up to %d characters: %s', self::ZONE, $pair));
            }
            $addresses[$zone[1]] = $zone[2];
        }

        return $addresses;
    }

    public static function bind(RouteCollection $routes): void
    {
        foreach ($routes as $route) {
            $role = $route->getDefault(self::ROLE);
            if (self::SHARED === $role) {
                continue;
            }
            if (null === $role && 1 === preg_match(self::ADMIN_PATH, $route->getPath())) {
                $role = self::ADMIN;
                $route->setDefault(self::ROLE, $role);
            }
            $served = \sprintf('context.getParameter("%s").serves(%s, context.getHost())', self::PARAMETER, \in_array($role, [self::SITE, self::ADMIN], true) ? '"'.$role.'"' : 'null');
            $condition = $route->getCondition();
            $route->setCondition('' === $condition ? $served : '('.$condition.') and '.$served);
        }
    }

    public function serves(?string $role, string $host): bool
    {
        if (null !== $this->zone($host)) {
            return self::ADMIN !== $role;
        }

        return null === $this->site || self::SHARED === $role || (self::SITE === $role) === ($this->site->getHost() === $host);
    }

    public function isSite(string $host): bool
    {
        return null !== $this->zone($host) || (null !== $this->site && $this->site->getHost() === $host);
    }

    public function zone(string $host): ?string
    {
        return array_find_key($this->zones, static fn (RequestContext $zone): bool => $zone->getHost() === $host);
    }

    public function address(?string $zone): RequestContext
    {
        return $this->zones[$zone ?? ''] ?? $this->default;
    }

    public function own(string $url): ?string
    {
        $host = parse_url($url, \PHP_URL_HOST);
        $path = Back::local($url);
        $own = array_find(array_filter([$this->default, $this->site, ...array_values($this->zones)]), static fn (RequestContext $known): bool => $known->getHost() === $host);

        return null === $own || null === $path ? null : self::url((clone $own)->setBaseUrl(''), $path);
    }

    public function joined(string $host): bool
    {
        return null === $this->site || null !== $this->zone($host);
    }

    public function name(?string $zone = null): string
    {
        return Hostname::unicode(($this->zones[$zone ?? ''] ?? $this->site ?? $this->default)->getHost());
    }

    /** @return list<string> */
    public function zones(): array
    {
        return array_keys($this->zones);
    }

    public function target(?string $role, RequestContext $current): ?RequestContext
    {
        if ($this->serves($role, $current->getHost())) {
            return null;
        }

        return self::with(self::SITE === $role ? $this->site ?? $this->default : $this->default, $current);
    }

    public function other(RequestContext $current): ?RequestContext
    {
        if (null !== $this->zone($current->getHost())) {
            return self::with($this->default, $current);
        }

        return null === $this->site ? null : self::with($this->site->getHost() === $current->getHost() ? $this->default : $this->site, $current);
    }

    public function cookieDomain(string $host): ?string
    {
        if (null === $this->site || null !== $this->zone($host)) {
            return null;
        }

        $other = array_reverse(explode('.', $this->default->getHost()));
        $common = [];
        foreach (array_reverse(explode('.', $this->site->getHost())) as $index => $label) {
            if (($other[$index] ?? null) !== $label) {
                break;
            }
            $common[] = $label;
        }

        return \count($common) < self::DOMAIN_LABELS ? null : implode('.', array_reverse($common));
    }

    public function root(RequestContext $current): string
    {
        $site = $this->target(self::SITE, $current) ?? (self::away($current) ? $current : null);

        return null === $site ? $current->getBaseUrl().'/' : self::url($site, '/');
    }

    public static function away(RequestContext $context): bool
    {
        return !\in_array($context->getParameter(self::SERVED), [null, $context->getHost()], true);
    }

    /** @return array<string, mixed> */
    public static function match(RouterInterface $router, RequestContext $host, string $path): array
    {
        $own = $router->getContext();
        $router->setContext($host);
        try {
            return $router->match($path);
        } finally {
            $router->setContext($own);
        }
    }

    /** @return array<string, mixed>|null */
    public static function find(RouterInterface $router, RequestContext $host, string $url): ?array
    {
        try {
            return self::match($router, $host, explode('?', $url, 2)[0]);
        } catch (Unmatched) {
            return null;
        }
    }

    public static function url(RequestContext $host, string $path): string
    {
        $port = match ($host->getScheme()) {
            'http' => 80 === $host->getHttpPort() ? '' : ':'.$host->getHttpPort(),
            'https' => 443 === $host->getHttpsPort() ? '' : ':'.$host->getHttpsPort(),
            default => '',
        };

        return $host->getScheme().'://'.$host->getHost().$port.$host->getBaseUrl().$path;
    }

    public static function same(RequestContext $host, Request $request): string
    {
        $query = $request->getQueryString();

        return self::url($host, $request->getPathInfo().(null === $query ? '' : '?'.$query));
    }

    private static function with(RequestContext $host, RequestContext $current): RequestContext
    {
        return (clone $host)->setParameters($current->getParameters())->setMethod($current->getMethod());
    }
}
