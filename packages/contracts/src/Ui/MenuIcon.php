<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// ACMS-UI-0307
enum MenuIcon: string implements Titled
{
    case Catalog = 'home';
    case Gauge = 'gauge';
    case Layers = 'layers';
    case Blocks = 'blocks';
    case Shapes = 'shapes';
    case Template = 'template';
    case Puzzle = 'puzzle';
    case Desktop = 'desktop';
    case Settings = 'settings';
    case Person = 'user';
    case People = 'users';
    case Invite = 'user-plus';
    case Building = 'building';
    case Globe = 'globe';
    case At = 'at';
    case Dns = 'dns';
    case Ip = 'ip';
    case Ftp = 'ftp';
    case Terminal = 'terminal';
    case Database = 'database';
    case Folder = 'folder';
    case Server = 'server';
    case Network = 'network';
    case Router = 'router';
    case Activity = 'activity';
    case Start = 'start';
    case Restore = 'restore';
    case Lock = 'lock';
    case Shield = 'shield';
    case Cart = 'cart';
    case Price = 'tag';
    case Package = 'package';
    case Export = 'export';
    case Gift = 'gift';
    case Star = 'star';
    case Heart = 'heart';
    case Invoice = 'invoice';
    case Card = 'card';
    case Banknote = 'banknote';
    case Bank = 'bank';
    case Calculator = 'calculator';
    case Lead = 'lead';
    case Phone = 'call';
    case Mail = 'mail';
    case Chat = 'chat';
    case Send = 'send';
    case Bell = 'bell';
    case News = 'megaphone';
    case Question = 'question';
    case Book = 'book';
    case Library = 'library';
    case Newspaper = 'newspaper';
    case Notebook = 'notebook';
    case Scroll = 'scroll';
    case Calendar = 'calendar';
    case Clock = 'clock';
    case Place = 'pin';
    case Photo = 'picture';

    public function label(): TranslatableInterface
    {
        return t('core.icon.'.$this->value);
    }
}
