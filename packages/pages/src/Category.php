<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum Category: string
{
    case Content = 'content';
    case Contact = 'contact';
    case Offer = 'offer';

    public function label(): TranslatableInterface
    {
        return t('pages.category.'.$this->value);
    }
}
