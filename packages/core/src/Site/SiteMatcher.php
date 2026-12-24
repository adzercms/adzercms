<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use Symfony\Bundle\FrameworkBundle\Routing\RedirectableCompiledUrlMatcher;
use Symfony\Component\Routing\RequestContext;

final class SiteMatcher extends RedirectableCompiledUrlMatcher
{
    /** @var array<string, list<array{array{_route: string}}>> */
    private readonly array $paths;

    /** @param array{bool, array<string, list<array{array{_route: string}}>>, array<mixed>, array<mixed>, ?\Closure} $compiledRoutes */
    public function __construct(array $compiledRoutes, RequestContext $context)
    {
        parent::__construct($compiledRoutes, $context);
        $this->paths = $compiledRoutes[1];
    }

    /** @return array<string, mixed> */
    public function match(string $pathinfo): array
    {
        if (Home::PATH === $pathinfo) {
            return parent::match($this->home() ?? $pathinfo);
        }

        $matched = parent::match($pathinfo);
        $home = Hosts::SITE === ($matched[Hosts::ROLE] ?? null) ? $this->route() : null;

        return null !== $home && $matched['_route'] === $home ? $this->redirect(Home::PATH, $home) + $matched : $matched;
    }

    private function home(): ?string
    {
        $hosts = $this->context->getParameter(Hosts::PARAMETER);
        $route = $hosts instanceof Hosts && $hosts->serves(Hosts::SITE, $this->context->getHost()) ? $this->route() : null;

        return null === $route ? null : array_find_key($this->paths, static fn (array $routes): bool => \in_array($route, array_column(array_column($routes, 0), '_route'), true));
    }

    private function route(): ?string
    {
        $home = $this->context->getParameter(Home::PARAMETER);

        return $home instanceof Home ? $home->route() : null;
    }
}
