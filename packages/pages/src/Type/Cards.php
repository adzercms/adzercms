<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Type;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type as FieldType;
use AdzerCMS\Core\Setting\Values;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

use function Symfony\Component\Translation\t;

#[AsTaggedItem(priority: 20)]
final class Cards extends Plain
{
    public function key(): string
    {
        return 'cards';
    }

    public function icon(): string
    {
        return 'columns';
    }

    public function fields(): array
    {
        return [self::title(), self::cards()];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        if (self::cards()->name !== $field->name) {
            return parent::check($field, $value);
        }
        foreach (Values::entries($field, $value) as $card) {
            if ('' !== $card[Button::LINK] && null !== ($refusal = Button::check(self::link(), $card[Button::LINK]))) {
                return $refusal;
            }
        }

        return null;
    }

    private static function link(): Field
    {
        return new Field(Button::LINK, t('pages.field.card_link'));
    }

    private static function cards(): Field
    {
        return new Field('cards', t('pages.field.cards'), FieldType::Rows, fields: [
            new Field('picture', t('pages.field.picture'), FieldType::Photo),
            self::title(),
            self::text(),
            self::link(),
        ]);
    }
}
