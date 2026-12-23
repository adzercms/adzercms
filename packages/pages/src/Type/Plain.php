<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Type;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type as FieldType;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Category;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

abstract class Plain implements Block
{
    public function label(): TranslatableInterface
    {
        return t('pages.block.'.$this->key());
    }

    public function category(): Category
    {
        return Category::Content;
    }

    public function template(): string
    {
        return '@Pages/blocks/'.$this->key().'.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        return [];
    }

    public function schema(array $values): ?array
    {
        return null;
    }

    public function sources(): array
    {
        return [];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return Button::check($field, $value);
    }

    protected static function title(): Field
    {
        return new Field(self::TITLE, t('pages.field.title'));
    }

    protected static function text(): Field
    {
        return new Field('text', t('pages.field.text'), FieldType::Lines);
    }

    protected static function markup(): Field
    {
        return new Field('text', t('pages.field.text'), FieldType::Markup);
    }
}
