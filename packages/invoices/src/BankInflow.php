<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Organizations\LegalForm;

final class BankInflow
{
    public function __construct(
        public readonly string $uid,
        public readonly string $account,
        public readonly \DateTimeImmutable $day,
        public readonly string $amount,
        public readonly ?string $payerInn,
        public readonly ?string $payerName,
        public readonly string $purpose,
    ) {
    }

    public static function read(string $uid, string $account, \DateTimeImmutable $day, string $amount, mixed $payerInn, mixed $payerName, mixed $purpose): self
    {
        $name = self::text($payerName);

        return new self($uid, $account, $day, $amount, self::text($payerInn), null === $name ? null : LegalForm::short($name), (string) self::text($purpose));
    }

    public function named(string $payerName): self
    {
        return new self($this->uid, $this->account, $this->day, $this->amount, $this->payerInn, $payerName, $this->purpose);
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && '' !== trim($value) ? trim($value) : null;
    }
}
