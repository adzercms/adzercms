<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology\Tests;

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
        self::assertSame(['the', 'operator', 'cab', 'the', 'cranes', 'hooks'], Words::of("The operator's cab, the cranes’ hooks"), 'a possessive');
    }

    #[TestWith(['купила', 'купить', false], 'the best parse')]
    #[TestWith(['голубей', 'голубь', false], 'a noun at an equal score')]
    #[TestWith(['елки', 'елка', false], 'ё of the normal form')]
    #[TestWith(['для', 'для', true], 'a preposition')]
    #[TestWith(['этими', 'этот', true], 'a pronominal adjective')]
    #[TestWith(['drawings', 'drawing', false], 'an English plural')]
    #[TestWith(['welded', 'weld', false], 'an English verb')]
    #[TestWith(['mice', 'mouse', false], 'an irregular plural')]
    #[TestWith(['bar', 'bar', false], 'an English noun that is a rare preposition')]
    #[TestWith(['with', 'with', true], 'an English preposition')]
    #[TestWith(['these', 'these', true], 'an English determiner')]
    #[TestWith(['is', 'be', true], 'an English auxiliary verb')]
    #[TestWith(['remanufactured', 'remanufacture', false], 'an English word with a prefix out of the dictionary')]
    #[TestWith(['dwg', 'dwg', false], 'a short Latin word out of the dictionary')]
    #[TestWith(['kk3200s', 'kk3200s', false], 'a Latin word with a digit')]
    #[Group('ACMS-MORPH-0009')]
    #[Group('ACMS-MORPH-0010')]
    #[Group('ACMS-MORPH-0011')]
    public function testLemmaIsTheNormalFormOfTheBestParse(string $token, string $lemma, bool $service): void
    {
        $word = self::words()->parse($token);

        self::assertSame([$lemma, $service], [$word->lemma, $word->service]);
        self::assertContains($lemma, $word->forms);
    }

    #[Group('ACMS-MORPH-0002')]
    #[Group('ACMS-MORPH-0003')]
    public function testFormsAreTheNormalFormsOfAllParses(): void
    {
        self::assertEqualsCanonicalizing(['axis', 'axe', 'ax'], self::words()->parse('axes')->forms);
        self::assertContains('opotopo', self::words()->parse('opotopos')->forms, 'an unknown word is parsed by its ending');
    }

    private static function words(): Words
    {
        return self::$words ??= new Words();
    }
}
