<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use Symfony\Contracts\Translation\TranslatableInterface;

final class BankFailed extends \RuntimeException
{
    public function __construct(public readonly TranslatableInterface $reason, ?\Throwable $previous = null)
    {
        parent::__construct('the bank refused the request', previous: $previous);
    }
}
