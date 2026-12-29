<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Invoices\Repository\InvoiceRepository;

use function Symfony\Component\Translation\t;

final readonly class InvoicePolicy implements AccountPolicy
{
    public function __construct(private InvoiceRepository $invoices)
    {
    }

    public function registration(): bool
    {
        return false;
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return false;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function removalRefusal(User $user): ?Refusal
    {
        return null === $this->invoices->findOneBy(['user' => $user]) ? null : new Refusal(t('invoices.user.kept'));
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        return null;
    }
}
