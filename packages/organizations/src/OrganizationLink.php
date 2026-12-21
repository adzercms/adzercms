<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Organizations\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface OrganizationLink
{
    /** @return array{route: string, params: array<string, mixed>, label: TranslatableInterface}|null */
    public function link(Organization $organization): ?array;
}
