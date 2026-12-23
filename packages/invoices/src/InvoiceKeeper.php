<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Organizations\Entity\Organization;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface InvoiceKeeper extends InvoiceOwner
{
    public function purpose(User $user, Organization $payer): string;

    public function suggested(User $user): ?string;

    /**
     * @param list<Organization> $payers
     *
     * @return list<Organization>
     */
    public function reminded(array $payers): array;
}
