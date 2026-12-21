<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Text\ValueSection;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class OrganizationValueSection implements ValueSection
{
    public function __construct(
        private OrganizationRepository $organizations,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function values(): array
    {
        return [] === $this->organizations->ofOperator(true) ? [] : ['list' => $this->urls->generate('cabinet_organizations', [], UrlGeneratorInterface::ABSOLUTE_URL)];
    }
}
