<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class ZoneTabs
{
    public const string PARAMETER = 'zone';

    public function __construct(
        private Hosts $hosts,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function chosen(): ?string
    {
        $zone = $this->requests->getCurrentRequest()?->query->getString(self::PARAMETER) ?? '';

        return match (true) {
            '' === $zone => null,
            \in_array($zone, $this->hosts->zones(), true) => $zone,
            default => throw new NotFoundHttpException(),
        };
    }

    #[AsTwigFunction('zone_name')]
    public function name(?string $zone): ?string
    {
        $zones = $this->hosts->zones();

        return match (true) {
            null !== $zone && !\in_array($zone, $zones, true) => $zone,
            [] === $zones => null,
            default => $this->hosts->name($zone),
        };
    }

    /** @return array<string, string> */
    #[AsTwigFunction('zone_query')]
    public function query(?string $zone = null): array
    {
        $zone ??= $this->chosen();

        return null === $zone ? [] : [self::PARAMETER => $zone];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<array{label: string, href: string, active: bool}>
     */
    #[AsTwigFunction('zone_tabs')]
    public function tabs(string $route, array $parameters = []): array
    {
        $zones = $this->hosts->zones();
        $chosen = $this->chosen();

        return [] === $zones ? [] : array_map(fn (?string $zone): array => [
            'label' => $this->hosts->name($zone),
            'href' => $this->urls->generate($route, null === $zone ? $parameters : [...$parameters, self::PARAMETER => $zone]),
            'active' => $zone === $chosen,
        ], [null, ...$zones]);
    }
}
