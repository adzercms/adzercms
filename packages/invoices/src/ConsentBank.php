<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

interface ConsentBank extends BankService
{
    public function consented(): bool;

    /** @throws BankFailed */
    public function consent(string $state, string $redirect): string;

    /** @return list<string> */
    public function origins(): array;

    /** @throws BankFailed */
    public function accept(string $code, string $redirect): void;
}
