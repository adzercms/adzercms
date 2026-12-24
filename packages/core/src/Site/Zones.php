<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use Symfony\Component\Routing\RequestContext;
use Twig\Attribute\AsTwigFunction;

final readonly class Zones
{
    public function __construct(private Hosts $hosts, private RequestContext $context)
    {
    }

    public function current(): ?string
    {
        return $this->hosts->zone($this->context->getHost());
    }

    public function name(): string
    {
        return $this->hosts->name($this->current());
    }

    #[AsTwigFunction('zone_address')]
    public function address(): string
    {
        return Hosts::url($this->hosts->address($this->current()), '/');
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function within(?string $zone, callable $callback): mixed
    {
        $address = $this->hosts->address($zone);
        if ($this->hosts->zone($address->getHost()) === $this->current()) {
            return $callback();
        }

        $own = clone $this->context;
        $this->move($address);
        if (!$own->hasParameter(Hosts::SERVED)) {
            $this->context->setParameter(Hosts::SERVED, $own->getHost());
        }
        try {
            return $callback();
        } finally {
            $this->move($own);
            $this->context->setParameters($own->getParameters());
        }
    }

    private function move(RequestContext $address): void
    {
        $this->context
            ->setScheme($address->getScheme())
            ->setHost($address->getHost())
            ->setHttpPort($address->getHttpPort())
            ->setHttpsPort($address->getHttpsPort())
            ->setBaseUrl($address->getBaseUrl());
    }
}
