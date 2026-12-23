<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Cancellation
{
    public function __construct(public ?TranslatableInterface $returned = null, public ?TranslatableInterface $reminder = null)
    {
    }
}
