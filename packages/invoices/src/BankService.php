<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Setting\Owner;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface BankService extends Owner
{
    public function ready(): bool;

    /** @return list<BankFact> */
    public function facts(): array;

    /** @throws BankFailed */
    public function maintain(\DateTimeImmutable $now): void;

    /**
     * @return list<BankInflow>
     *
     * @throws BankFailed
     */
    public function inflows(string $account, \DateTimeImmutable $day, bool $today): array;
}
