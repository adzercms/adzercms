<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Pages\Album;
use Symfony\Component\HttpFoundation\File\File;

final readonly class SampleAlbum implements Album
{
    public const PICTURE = 'sample';

    private const WIDTH = 1280;
    private const HEIGHT = 720;
    private const DRAWING = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1280 720"><rect width="1280" height="720" fill="#c4cad4"/>'
        .'<g transform="translate(460 180) scale(15)" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/></g></svg>';

    public function __construct(private Album $album)
    {
    }

    public function store(File $picture): string
    {
        return $this->album->store($picture);
    }

    public function path(string $name): ?string
    {
        return $this->album->path($name);
    }

    public function shown(string $name): ?array
    {
        return self::PICTURE === $name
            ? ['src' => 'data:image/svg+xml,'.rawurlencode(self::DRAWING), 'width' => self::WIDTH, 'height' => self::HEIGHT]
            : $this->album->shown($name);
    }

    public function listed(): array
    {
        return $this->album->listed();
    }

    public function entry(string $name): array
    {
        return $this->album->entry($name);
    }

    public function drop(array $values): void
    {
        $this->album->drop($values);
    }
}
