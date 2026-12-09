<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

enum PlaceKind: string
{
    case Page = 'page';
    case Part = 'part';
    case Letter = 'letter';
    case Notice = 'notice';
}
