<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Organizations\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface OrganizationFields
{
    /** @return array{template: string, context: array<string, mixed>}|null */
    public function fields(Organization $organization, ?Request $input): ?array;

    /** @return array<string, array{on: bool, label: TranslatableInterface}> */
    public function checks(Organization $organization, ?Request $input): array;

    /** @return array<array-key, mixed> */
    public function stored(Organization $organization): array;

    public function store(Organization $organization, Request $input): void;
}
