<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Captcha;

use AdzerCMS\Contracts\Ui\Badge;

use function Symfony\Component\Translation\t;

enum Probe: string
{
    case Accepted = 'accepted';
    case Refused = 'refused';
    case Open = 'open';
    case Silent = 'silent';

    public function badge(): Badge
    {
        $label = t('core.captcha.probe.'.$this->value);

        return match ($this) {
            self::Accepted => Badge::good($label),
            self::Silent => Badge::warn($label),
            self::Refused, self::Open => Badge::bad($label),
        };
    }
}
