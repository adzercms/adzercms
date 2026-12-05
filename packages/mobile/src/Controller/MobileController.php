<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Controller;

use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Seo\Unindexed;
use AdzerCMS\Mobile\Section;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class MobileController
{
    /** @param iterable<Section> $sections */
    public function __construct(
        #[AutowireIterator(Section::class)]
        private iterable $sections,
        private Bundles $bundles,
    ) {
    }

    #[Route('/api/mobile', name: 'mobile_sections', methods: ['GET'], defaults: [Unindexed::ROUTE => true])]
    public function sections(): JsonResponse
    {
        $sections = [];
        foreach ($this->sections as $section) {
            $data = $section->data();
            if ([] !== $data) {
                $sections[Registry::lowerKey($this->bundles->owner($section))] = $data;
            }
        }

        return new JsonResponse(['sections' => (object) $sections]);
    }
}
