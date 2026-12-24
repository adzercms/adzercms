<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Ui\Badged;
use AdzerCMS\Core\Ui\State;
use AdzerCMS\Payments\PaymentStatus;

final readonly class Operation
{
    public function __construct(
        public int $id,
        public string $source,
        public \DateTimeImmutable $at,
        public LedgerKind $kind,
        public string $description,
        public string $amount,
        public string $currency,
        public ?PaymentStatus $status,
        public ?string $payment,
        public string $number,
        public ?string $owner,
        public int $ownerId,
        public bool $manual,
        public ?string $method,
        public ?string $operationId,
        public bool $revocable,
    ) {
    }

    public function state(): Badged
    {
        return $this->status ?? State::Done;
    }
}
