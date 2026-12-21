<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Organizations\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface OrganizationPolicy
{
    public function removalRefusal(Organization $organization): ?Refusal;
}
