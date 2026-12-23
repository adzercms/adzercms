<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

enum ThemeRole: string
{
    case Background = '--bg';
    case Surface = '--surface';
    case Text = '--text';
    case Muted = '--text-muted';
    case Border = '--border';
    case Accent = '--primary';
    case OnAccent = '--on-primary';
    case AccentText = '--primary-text';
    case Error = '--error';
    case Success = '--success';
    case Warning = '--warning';
}
