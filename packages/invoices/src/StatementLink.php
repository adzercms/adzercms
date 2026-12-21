<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\OrganizationLink;

use function Symfony\Component\Translation\t;

final readonly class StatementLink implements OrganizationLink
{
    public function link(Organization $organization): ?array
    {
        return null === $organization->getUser() || null === $organization->getId()
            ? null
            : ['route' => 'invoice_statement', 'params' => ['organization' => $organization->getId()], 'label' => t('invoices.file.statement')];
    }
}
