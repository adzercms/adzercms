<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum Group: string implements Titled
{
    case Place = 'place';
    case Text = 'text';
    case Background = 'background';
    case Decoration = 'decoration';
    case Spacing = 'spacing';
    case Size = 'size';
    case Visibility = 'visibility';
    case Appearance = 'appearance';
    case Pin = 'pin';
    case Window = 'window';

    public function label(): TranslatableInterface
    {
        return t('pages.style.group.'.$this->value);
    }

    public function fits(bool $block): bool
    {
        return match ($this) {
            self::Place => !$block,
            self::Pin, self::Window => $block,
            default => true,
        };
    }
}
