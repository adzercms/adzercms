<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

final readonly class Post
{
    private const PARAGRAPH = "\n\n";
    private const CUT = '…';

    /** @param list<string> $photos */
    public function __construct(
        public string $title,
        public string $text = '',
        public ?string $address = null,
        public array $photos = [],
        public ?string $video = null,
    ) {
    }

    /** @param list<string> $photos */
    public function illustrated(array $photos): self
    {
        return new self($this->title, $this->text, $this->address, $photos, $this->video);
    }

    public function message(int $limit): string
    {
        $text = trim($this->text);
        $whole = $this->joined($text);
        $excess = self::length($whole) - $limit;
        if ($excess <= 0) {
            return $whole;
        }

        $kept = mb_strlen($text) - $excess - mb_strlen(self::CUT);

        return $this->joined($kept > 0 ? self::words($text, $kept).self::CUT : '');
    }

    private function joined(string $text): string
    {
        return implode(self::PARAGRAPH, array_filter([trim($this->title), $text, (string) $this->address], static fn (string $part): bool => '' !== $part));
    }

    private static function words(string $text, int $length): string
    {
        $kept = mb_substr($text, 0, $length);

        return rtrim(1 === preg_match('/^\s/u', mb_substr($text, $length, 1)) ? $kept : (string) preg_replace('/(?<=\s)\S+$/u', '', $kept));
    }

    private static function length(string $text): int
    {
        return intdiv(\strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
