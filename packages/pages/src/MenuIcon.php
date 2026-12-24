<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum MenuIcon: string
{
    case Catalog = 'home';
    case Cart = 'cart';
    case Phone = 'call';
    case Chat = 'chat';
    case Place = 'pin';
    case Person = 'user';
    case Price = 'tag';
    case Question = 'question';
    case News = 'megaphone';
    case Photo = 'picture';

    public const int LENGTH = 20;

    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Catalog => t('pages.icon.catalog'),
            self::Cart => t('pages.icon.cart'),
            self::Phone => t('pages.icon.phone'),
            self::Chat => t('pages.icon.chat'),
            self::Place => t('pages.icon.place'),
            self::Person => t('pages.icon.person'),
            self::Price => t('pages.icon.price'),
            self::Question => t('pages.icon.question'),
            self::News => t('pages.icon.news'),
            self::Photo => t('pages.icon.photo'),
        };
    }
}
