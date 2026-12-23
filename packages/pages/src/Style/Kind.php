<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

enum Kind: string
{
    case Color = 'color';
    case Length = 'length';
    case Choice = 'choice';
    case Fraction = 'fraction';
    case Order = 'order';
    case Picture = 'picture';
    case Time = 'time';
    case Gradient = 'gradient';
    case Angle = 'angle';
    case Stops = 'stops';
    case Shadow = 'shadow';
    case Turn = 'turn';
    case Font = 'font';
}
