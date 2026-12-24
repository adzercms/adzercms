<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum PublicationState: string implements Badged
{
    case Waiting = 'waiting';
    case Sending = 'sending';
    case Published = 'published';
    case Refused = 'refused';

    public function label(): TranslatableInterface
    {
        return t('posts.state.'.$this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Waiting, self::Sending => 'warning',
            self::Published => 'success',
            self::Refused => 'danger',
        };
    }
}
