<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology\Tests;

use AdzerCMS\Morphology\Analyzer;
use AdzerCMS\Morphology\Words;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WordsTest extends TestCase
{
    private static ?Words $words = null;

    #[Group('ACMS-MORPH-0008')]
    public function testWordsOfATextAreItsLettersAndDigitsFolded(): void
    {
        self::assertSame(['елка', 'и', 'елка', '60cm', '220', 'в'], Words::of("Ёлка — и е\u{308}лка, 60㎝: «220 В»"));
    }

    #[TestWith(['купила', 'купить', false], 'the best parse')]
    #[TestWith(['голубей', 'голубь', false], 'a noun at an equal score')]
    #[TestWith(['елки', 'елка', false], 'ё of the normal form')]
    #[TestWith(['для', 'для', true], 'a preposition')]
    #[TestWith(['этими', 'этот', true], 'a pronominal adjective')]
    #[Group('ACMS-MORPH-0009')]
    public function testLemmaIsTheNormalFormOfTheBestParse(string $token, string $lemma, bool $service): void
    {
        $word = self::words()->parse($token);

        self::assertSame([$lemma, $service], [$word->lemma, $word->service]);
        self::assertContains($lemma, $word->forms);
    }

    private static function words(): Words
    {
        return self::$words ??= new Words(new Analyzer());
    }
}
