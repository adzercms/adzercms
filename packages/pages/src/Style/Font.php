<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

enum Font: string implements Titled
{
    case Inter = 'inter';
    case Onest = 'onest';
    case Manrope = 'manrope';
    case Montserrat = 'montserrat';
    case Rubik = 'rubik';
    case Nunito = 'nunito';
    case Oswald = 'oswald';
    case Unbounded = 'unbounded';
    case RobotoSlab = 'roboto-slab';
    case Lora = 'lora';
    case PlayfairDisplay = 'playfair-display';
    case Cormorant = 'cormorant';
    case Caveat = 'caveat';

    public function label(): TranslatableInterface
    {
        return new StaticMessage($this->family());
    }

    public function family(): string
    {
        return match ($this) {
            self::RobotoSlab => 'Roboto Slab',
            self::PlayfairDisplay => 'Playfair Display',
            default => $this->name,
        };
    }

    public function css(): string
    {
        return "'".$this->family()."',".match ($this) {
            self::RobotoSlab, self::Lora, self::PlayfairDisplay, self::Cormorant => 'serif',
            self::Caveat => 'cursive',
            default => 'sans-serif',
        };
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
