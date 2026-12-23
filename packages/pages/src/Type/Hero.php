<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Type;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type as FieldType;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Category;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 50)]
final class Hero extends Call
{
    public function key(): string
    {
        return 'hero';
    }

    public function category(): Category
    {
        return Category::Content;
    }

    public function icon(): string
    {
        return 'cover';
    }

    public function fields(): array
    {
        return [self::title(), self::markup(), new Field('picture', t('pages.field.picture'), FieldType::Photo), ...Button::fields()];
    }

    public function data(array $values, Album $album): array
    {
        return ['place' => Fragment::SITE_HERO];
    }
}
