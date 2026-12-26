<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site\Fixture;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\TrustedHosts;
use AdzerCMS\Core\Site\ZoneLinks;
use AdzerCMS\Core\Site\Zones;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

#[AsController]
final readonly class Signpost implements Pages
{
    public const string LOCAL = 'local';
    public const string UNLISTED = 'unlisted';

    public function __construct(private Zones $zones)
    {
    }

    public function pages(): array
    {
        return [new PageSet('fixture_signpost', static fn (): array => [], $this->find(...))];
    }

    #[Route('/signpost/{name}', name: 'fixture_signpost', defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    #[Route('/inside/{name}', name: 'fixture_inside', methods: ['GET'])]
    public function show(ZoneLinks $links, Indexing $indexing): JsonResponse
    {
        $shown = [];
        foreach ($links->all() as $link) {
            $shown[$link->language->locale] = $link->address;
        }

        return new JsonResponse(['links' => $shown, 'alternates' => $indexing->head()->alternates]);
    }

    /** @param list<string> $patterns */
    #[Route('/names', name: 'fixture_names', methods: ['GET'])]
    public function names(#[Autowire(TrustedHosts::PATTERNS)] array $patterns): JsonResponse
    {
        return new JsonResponse($patterns);
    }

    /** @param array<string, string> $parameters */
    private function find(array $parameters): ?Page
    {
        $name = $parameters['name'] ?? '';

        return self::UNLISTED === $name || (self::LOCAL === $name && null !== $this->zones->current())
            ? null
            : new Page('fixture_signpost', new TranslatableMessage('fixture.signpost'), parameters: ['name' => $name]);
    }
}
