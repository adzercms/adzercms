<?php

declare(strict_types=1);

namespace AdzerCMS\Payments;

enum ItemSubject: string
{
    case Goods = 'goods';
    case Service = 'service';
    case IntellectualActivity = 'intellectual_activity';
}
