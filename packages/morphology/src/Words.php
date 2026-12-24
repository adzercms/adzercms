<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

final readonly class Words
{
    private const string WORD = '/[\p{L}\p{N}]+/u';
    private const string POSSESSIVE = '/(?<=\p{Latin})[\'’]s(?![\p{L}\p{N}])/u';
    private const string NOUN = 'NOUN';
    private const array SERVICE = ['PREP', 'CONJ', 'PRCL', 'INTJ', 'NPRO', 'Apro'];

    private Analyzer $russian;
    private Analyzer $english;

    public function __construct()
    {
        $this->russian = new Analyzer(new Russian());
        $this->english = new Analyzer(new English());
    }

    public static function fold(string $text): string
    {
        return str_replace('ё', 'е', mb_strtolower((string) \Normalizer::normalize($text, \Normalizer::NFKC)));
    }

    /** @return list<string> */
    public static function of(string $text): array
    {
        preg_match_all(self::WORD, (string) preg_replace(self::POSSESSIVE, '', self::fold($text)), $found);

        return $found[0];
    }

    public function parse(string $word): Word
    {
        $parses = (1 === preg_match('/\p{Cyrillic}/u', $word) ? $this->russian : $this->english)->parse($word);
        $best = $parses[0];
        foreach ($parses as $parse) {
            if ($parse->score > $best->score || ($parse->score === $best->score && !self::noun($best) && self::noun($parse))) {
                $best = $parse;
            }
        }

        return new Word(
            array_values(array_unique(array_map(static fn (Parse $parse): string => self::fold($parse->normalForm), $parses))),
            self::fold($best->normalForm),
            [] !== array_intersect(self::grammemes($best), self::SERVICE),
        );
    }

    private static function noun(Parse $parse): bool
    {
        return self::NOUN === self::grammemes($parse)[0];
    }

    /** @return non-empty-list<string> */
    private static function grammemes(Parse $parse): array
    {
        return explode(',', (new Tag($parse->tag))->grammemes);
    }
}
