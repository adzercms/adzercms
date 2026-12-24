<?php

declare(strict_types=1);

namespace AdzerCMS\Payments;

enum Withdrawal
{
    case Unpaid;
    case Returned;
    case Owed;
}
