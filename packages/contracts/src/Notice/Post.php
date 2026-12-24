<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

final readonly class Post
{
    public const PHOTO = 'photo';
    public const VIDEO = 'video';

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

    /**
     * @param array<string, string> $clips
     *
     * @return list<array{self::PHOTO|self::VIDEO, resource}>
     */
    public function media(int $count, array $clips, int $size): array
    {
        $clip = $this->clip($clips, $size);
        $media = [];
        foreach (\array_slice($this->photos, 0, null === $clip ? $count : $count - 1) as $photo) {
            $media[] = [self::PHOTO, self::opened($photo)];
        }

        return null === $clip ? $media : [...$media, [self::VIDEO, $clip]];
    }

    /**
     * @param array<string, string> $extensions
     *
     * @return resource|null
     */
    private function clip(array $extensions, int $size)
    {
        if (null === $this->video || !is_file($this->video) || filesize($this->video) > $size) {
            return null;
        }
        $type = (string) mime_content_type($this->video);

        return isset($extensions[$type])
            ? self::opened($this->video, ['http' => ['filename' => self::VIDEO.'.'.$extensions[$type], 'content_type' => $type]])
            : null;
    }

    /**
     * @param array<string, array<string, string>> $options
     *
     * @return resource
     */
    private static function opened(string $path, array $options = [])
    {
        $file = fopen($path, 'r');
        if (false === $file) {
            throw new \RuntimeException(\sprintf('file %s of the post is not readable', $path));
        }
        stream_context_set_options($file, $options);

        return $file;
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
