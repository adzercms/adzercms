<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Type;

use AdzerCMS\Pages\Category;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 50)]
class Call extends Plain
{
    public function key(): string
    {
        return 'call';
    }

    public function category(): Category
    {
        return Category::Contact;
    }

    public function icon(): string
    {
        return 'megaphone';
    }

    public function fields(): array
    {
        return [self::title(), self::markup(), ...Button::fields()];
    }

    public function template(): string
    {
        return '@Pages/blocks/lead.html.twig';
    }
}
