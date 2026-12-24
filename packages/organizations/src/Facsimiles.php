<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Organizations\Entity\Organization;
use Symfony\Component\HttpFoundation\File\File;

final readonly class Facsimiles
{
    public const SIGNATURE = 'signature';
    public const STAMP = 'stamp';
    public const PLACE = 'facsimiles';

    private const SIDE = 720;

    public function __construct(
        private Photos $photos,
    ) {
    }

    public function keep(Organization $organization, string $kind, File $file): ?Refusal
    {
        $refusal = Photos::refusal([$file]);
        if (null !== $refusal) {
            return $refusal;
        }

        self::place($organization, $kind, $this->photos->store($file, self::PLACE, self::SIDE));

        return null;
    }

    public function drop(Organization $organization, string $kind): void
    {
        self::place($organization, $kind, null);
    }

    public function dataUri(Organization $organization, string $kind): ?string
    {
        $name = self::STAMP === $kind ? $organization->getStamp() : $organization->getSignature();

        return null === $name ? null : $this->photos->dataUri(self::PLACE, $name);
    }

    private static function place(Organization $organization, string $kind, ?string $name): void
    {
        self::STAMP === $kind ? $organization->setStamp($name) : $organization->setSignature($name);
    }
}
