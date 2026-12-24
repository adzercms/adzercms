<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

use AdzerCMS\Morphology\Unit\DictionaryUnit;
use AdzerCMS\Morphology\Unit\InitialsUnit;
use AdzerCMS\Morphology\Unit\KnownPrefixUnit;
use AdzerCMS\Morphology\Unit\KnownSuffixUnit;
use AdzerCMS\Morphology\Unit\LatinUnit;
use AdzerCMS\Morphology\Unit\NumberUnit;
use AdzerCMS\Morphology\Unit\RomanNumberUnit;
use AdzerCMS\Morphology\Unit\UnknownPrefixUnit;

final readonly class Russian implements Language
{
    public const array SUBSTITUTES = ['е' => ['ё']];

    public const string INITIALS = 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЭЮЯ';

    public const array KNOWN_PREFIXES = [
        'авиа', 'авто', 'аква', 'анти', 'антропо', 'архи', 'арт', 'астро', 'аудио', 'аэро', 'без', 'бес', 'био', 'вело',
        'взаимо', 'вне', 'внутри', 'видео', 'вперед', 'впереди', 'гекто', 'гелио', 'гео', 'гетеро', 'гига', 'гигро', 'гипер',
        'гипо', 'гомо', 'дву', 'двух', 'де', 'дез', 'дека', 'деци', 'дис', 'до', 'евро', 'за', 'зоо', 'интер', 'инфра',
        'квази', 'кило', 'кино', 'контр', 'космо', 'крипто', 'лже', 'макро', 'макси', 'мало', 'меж', 'медиа', 'мега', 'мета',
        'метео', 'метро', 'микро', 'милли', 'мини', 'моно', 'мото', 'много', 'мульти', 'нано', 'нарко', 'не', 'небез', 'недо',
        'нейро', 'нео', 'низко', 'обще', 'одно', 'около', 'орто', 'палео', 'пан', 'пара', 'пента', 'пере', 'пиро', 'поли',
        'полу', 'после', 'пост', 'порно', 'пра', 'пред', 'противо', 'прото', 'псевдо', 'радио', 'разно', 'ре', 'ретро', 'само',
        'санти', 'сверх', 'спец', 'суб', 'супер', 'супра', 'теле', 'тетра', 'транс', 'ультра', 'экзо', 'эко', 'эндо', 'экс',
        'экстра', 'электро', 'энерго', 'этно',
    ];

    public function dictionary(): string
    {
        return 'adzercms/morphology-ru';
    }

    public function units(Dictionary $dictionary, \Closure $analyze): array
    {
        $words = new DictionaryUnit($dictionary);

        return [
            [$words, new InitialsUnit(InitialsUnit::FIRST_NAME), new InitialsUnit(InitialsUnit::PATRONYMIC)],
            [new NumberUnit()],
            [new RomanNumberUnit(), new LatinUnit()],
            [new KnownPrefixUnit($analyze, self::KNOWN_PREFIXES)],
            [new UnknownPrefixUnit($words), new KnownSuffixUnit($dictionary)],
        ];
    }
}
