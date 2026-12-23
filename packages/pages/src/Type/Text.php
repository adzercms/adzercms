<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Type;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 40)]
final class Text extends Plain
{
    public function key(): string
    {
        return 'text';
    }

    public function icon(): string
    {
        return 'paragraph';
    }

    public function fields(): array
    {
        return [self::title(), self::markup()];
    }
}
