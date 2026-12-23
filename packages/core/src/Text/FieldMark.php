<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use Twig\Attribute\AsTwigFunction;

final class FieldMark
{
    private const MARK = ' data-field="%s" data-field-type="%s"';

    #[AsTwigFunction('field_mark', isSafe: ['html'])]
    public static function of(mixed $value): string
    {
        return $value instanceof FieldText
            ? \sprintf(self::MARK, htmlspecialchars($value->path, \ENT_QUOTES), strtolower($value->type->name))
            : '';
    }
}
