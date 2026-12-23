<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum State: string implements Titled
{
    public const MARK = ':';

    case Hover = 'hover';
    case LinkHover = 'link-hover';

    public function label(): TranslatableInterface
    {
        return t('pages.style.state.'.$this->value);
    }

    public function part(): string
    {
        return match ($this) {
            self::Hover => '',
            self::LinkHover => ' a',
        };
    }
}
