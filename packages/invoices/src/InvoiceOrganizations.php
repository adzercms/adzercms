<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\OrganizationPolicy;

use function Symfony\Component\Translation\t;

final readonly class InvoiceOrganizations implements OrganizationPolicy
{
    public function __construct(private InvoiceRepository $invoices)
    {
    }

    public function removalRefusal(Organization $organization): ?Refusal
    {
        return null === $this->invoices->findOneBy(['payer' => $organization]) && null === $this->invoices->findOneBy(['seller' => $organization])
            ? null
            : new Refusal(t('invoices.refusal.documents'));
    }
}
