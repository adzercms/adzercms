<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Core\Account\LanguageName;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Security\ZoneArrival;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Language;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class ZoneLinks
{
    public const string ROUTE = 'zone';

    public function __construct(
        private Hosts $hosts,
        private Zones $zones,
        private Language $language,
        private Indexing $indexing,
        private RequestStack $requests,
        private Security $security,
        private UrlGeneratorInterface $urls,
        private LoginLinkHandlerInterface $keys,
    ) {
    }

    /** @return list<ZoneLink> */
    #[AsTwigFunction('zone_links')]
    public function all(): array
    {
        $request = $this->requests->getCurrentRequest();
        if (null === $request || [] === $this->hosts->zones()) {
            return [];
        }

        $head = $this->indexing->head();
        $entered = null !== $this->user();
        $links = [];
        $visited = $request->attributes->has('_route') && Hosts::ADMIN !== $request->attributes->get(Hosts::ROLE);
        foreach (\array_slice($this->language->zones(), 1) as $language => $zone) {
            $kept = $visited && (null === $head->page || isset($head->alternates[$language]));
            $address = $this->address($request, $zone, $kept);
            $links[] = new ZoneLink(new LanguageName($language), $entered ? $this->urls->generate(self::ROUTE, [ZoneArrival::TARGET => $address]) : $address);
        }

        return $links;
    }

    public function follow(string $asked): ?string
    {
        $address = $this->hosts->own($asked);
        $user = $this->user();
        $zone = $this->hosts->zone((string) parse_url((string) $address, \PHP_URL_HOST));
        if (null === $address || null === $user || $zone === $this->zones->current()) {
            return $address;
        }

        return $this->zones->within($zone, fn (): string => $this->keys->createLoginLink($user)->getUrl()).'&'.http_build_query([ZoneArrival::TARGET => $address]);
    }

    private function address(Request $request, ?string $zone, bool $kept): string
    {
        return $this->zones->within($zone, function () use ($request, $kept): string {
            $context = $this->urls->getContext();
            $role = $kept ? $request->attributes->get(Hosts::ROLE) : Hosts::SITE;
            $host = $this->hosts->target(\is_string($role) ? $role : null, $context) ?? $context;

            return $kept ? Hosts::same($host, $request) : Hosts::url($host, '/');
        });
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User && !$this->security->isGranted(AuthenticatedVoter::IS_IMPERSONATOR) ? $user : null;
    }
}
