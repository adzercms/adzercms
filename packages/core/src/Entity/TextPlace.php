<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Entity;

use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Text\PlaceKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TextPlaceRepository::class)]
#[ORM\Table(name: 'text_place')]
#[ORM\Index(name: 'idx_text_place_place', columns: ['kind', 'place'])]
class TextPlace
{
    public const KIND = 8;
    public const PLACE = 255;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: Text::DOMAIN)]
        public readonly string $domain,
        #[ORM\Id]
        #[ORM\Column(length: Text::MESSAGE)]
        public readonly string $message,
        #[ORM\Id]
        #[ORM\Column(length: self::KIND, enumType: PlaceKind::class)]
        public readonly PlaceKind $kind,
        #[ORM\Id]
        #[ORM\Column(length: self::PLACE)]
        public readonly string $place,
        #[ORM\Column(length: self::PLACE, nullable: true)]
        public readonly ?string $page,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public readonly ?string $url,
        #[ORM\Column]
        public readonly bool $site,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public readonly \DateTimeImmutable $seenAt,
    ) {
    }
}
