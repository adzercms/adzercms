<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use Doctrine\ORM\Mapping as ORM;

// ACMS-SHOP-0318
#[ORM\Embeddable]
class Parcel
{
    public const string WEIGHT = 'weight';
    public const string LENGTH = 'length';
    public const string WIDTH = 'width';
    public const string HEIGHT = 'height';
    public const array SIZES = [self::WEIGHT, self::LENGTH, self::WIDTH, self::HEIGHT];
    public const int LIMIT = 10_000;

    private const int GRAMS = 1000;
    private const int MILLIMETERS = 10;
    private const int PRECISION = 6;

    private function __construct(
        #[ORM\Column(nullable: true)]
        private ?int $weight,
        #[ORM\Column(nullable: true)]
        private ?int $length,
        #[ORM\Column(nullable: true)]
        private ?int $width,
        #[ORM\Column(nullable: true)]
        private ?int $height,
    ) {
    }

    /** @param array<string, string> $typed */
    public static function parse(array $typed): ?self
    {
        $weight = self::whole($typed[self::WEIGHT] ?? '', self::GRAMS);
        $length = self::whole($typed[self::LENGTH] ?? '', self::MILLIMETERS);
        $width = self::whole($typed[self::WIDTH] ?? '', self::MILLIMETERS);
        $height = self::whole($typed[self::HEIGHT] ?? '', self::MILLIMETERS);

        return null === $weight || null === $length || null === $width || null === $height ? null : new self($weight, $length, $width, $height);
    }

    public function isKnown(): bool
    {
        return null !== $this->weight;
    }

    public function grams(): int
    {
        return (int) $this->weight;
    }

    /** @return array<string, string> */
    public function typed(): array
    {
        return [
            self::WEIGHT => (string) ((int) $this->weight / self::GRAMS),
            self::LENGTH => (string) ((int) $this->length / self::MILLIMETERS),
            self::WIDTH => (string) ((int) $this->width / self::MILLIMETERS),
            self::HEIGHT => (string) ((int) $this->height / self::MILLIMETERS),
        ];
    }

    private static function whole(string $typed, int $parts): ?int
    {
        $size = filter_var(str_replace([' ', "\u{a0}", ','], ['', '', '.'], $typed), \FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => self::LIMIT]]);
        $whole = (int) ceil(round((float) $size * $parts, self::PRECISION));

        return $whole > 0 ? $whole : null;
    }
}
