<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Session;

use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum LoginState: string implements Badged
{
    case Live = '1';
    case Ended = '0';

    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Live => t('core.state.active'),
            self::Ended => t('core.login_state.ended'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Live => 'success',
            self::Ended => 'secondary',
        };
    }
}
