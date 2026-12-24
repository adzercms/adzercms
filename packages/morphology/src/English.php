<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

use AdzerCMS\Morphology\Unit\DictionaryUnit;
use AdzerCMS\Morphology\Unit\KnownSuffixUnit;
use AdzerCMS\Morphology\Unit\LatinUnit;
use AdzerCMS\Morphology\Unit\NumberUnit;
use AdzerCMS\Morphology\Unit\RomanNumberUnit;
use AdzerCMS\Morphology\Unit\UnknownPrefixUnit;

final readonly class English implements Language
{
    public function dictionary(): string
    {
        return 'adzercms/morphology-en';
    }

    public function units(Dictionary $dictionary, \Closure $analyze): array
    {
        $words = new DictionaryUnit($dictionary);

        return [
            [$words],
            [new NumberUnit()],
            [new RomanNumberUnit(), new LatinUnit(numbered: true)],
            [new UnknownPrefixUnit($words), new KnownSuffixUnit($dictionary)],
            [new LatinUnit()],
        ];
    }
}
