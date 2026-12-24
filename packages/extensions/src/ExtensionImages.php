<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions;

use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Photo\SentPhotos;
use AdzerCMS\Extensions\Entity\Extension;

final readonly class ExtensionImages
{
    public const KEPT = 'images';
    public const MAX = 8;
    public const PLACE = 'extensions';

    private const SIDE = 1920;

    public function __construct(private Photos $photos)
    {
    }

    public function attach(Extension $extension, SentPhotos $images): void
    {
        $extension->picture($images->store($this->photos, self::PLACE, self::SIDE));
    }

    public function path(string $name): ?string
    {
        return $this->photos->path(self::PLACE, $name);
    }

    /** @return list<string> */
    public static function files(Extension $extension): array
    {
        return array_map(static fn (string $name): string => Photos::relative(self::PLACE, $name), $extension->getImages());
    }
}
