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

        $this->drop($organization, $kind);
        $name = $this->photos->store($file, self::PLACE, self::SIDE);
        self::STAMP === $kind ? $organization->setStamp($name) : $organization->setSignature($name);

        return null;
    }

    public function drop(Organization $organization, string $kind): void
    {
        $name = self::name($organization, $kind);
        if (null !== $name) {
            $this->photos->drop(self::PLACE, [$name]);
        }
        self::STAMP === $kind ? $organization->setStamp(null) : $organization->setSignature(null);
    }

    public function dataUri(Organization $organization, string $kind): ?string
    {
        $name = self::name($organization, $kind);

        return null === $name ? null : $this->photos->dataUri(self::PLACE, $name);
    }

    private static function name(Organization $organization, string $kind): ?string
    {
        return self::STAMP === $kind ? $organization->getStamp() : $organization->getSignature();
    }
}
