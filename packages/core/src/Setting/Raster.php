<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Setting;

final class Raster
{
    private const LIGHT = 'ffffff';
    private const OPAQUE = 'ff';
    private const DENSITY = 96.0;
    private const SAMPLE = 200;
    private const NEAR = 0.15;
    private const NOTICED = 24;

    public static function of(string $path, int $width, int $height): \Imagick
    {
        if ('svg' !== pathinfo($path, \PATHINFO_EXTENSION)) {
            return self::widest(new \Imagick($path));
        }

        $source = Images::fixed((string) file_get_contents($path));
        $natural = self::vector($source, self::DENSITY);

        return self::vector($source, self::DENSITY * min($width / $natural->getImageWidth(), $height / $natural->getImageHeight()));
    }

    public static function contrast(\Imagick $picture): string
    {
        $light = $dark = 0;
        foreach (self::pixels(self::sample($picture)) as [$red, $green, $blue, $alpha]) {
            if ($alpha >= 128) {
                $luminance = (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue) / 255;
                $light += (int) ($luminance > 1 - self::NEAR);
                $dark += (int) ($luminance < self::NEAR);
            }
        }

        return $light > $dark ? Images::INK : self::LIGHT;
    }

    public static function field(\Imagick $picture): string
    {
        $right = $picture->getImageWidth() - 1;
        $bottom = $picture->getImageHeight() - 1;
        $corners = array_unique(array_map(
            static fn (array $at): string => vsprintf('%02x%02x%02x%02x', $picture->exportImagePixels($at[0], $at[1], 1, 1, 'RGBA', \Imagick::PIXEL_CHAR)),
            [[0, 0], [$right, 0], [0, $bottom], [$right, $bottom]],
        ));

        return 1 === \count($corners) && str_ends_with($corners[0], self::OPAQUE) ? substr($corners[0], 0, 6) : self::contrast($picture);
    }

    public static function reach(\Imagick $picture, string $field): float
    {
        $sample = self::sample($picture);
        $sample->setImageBackgroundColor('#'.$field);
        $sample = $sample->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
        $width = $sample->getImageWidth();
        $height = $sample->getImageHeight();
        $ground = array_map(hexdec(...), str_split($field, 2));

        $reach = 0.0;
        foreach (self::pixels($sample) as $index => $pixel) {
            if (max(abs($pixel[0] - $ground[0]), abs($pixel[1] - $ground[1]), abs($pixel[2] - $ground[2])) > self::NOTICED) {
                $reach = max($reach, hypot($index % $width + 0.5 - $width / 2, intdiv($index, $width) + 0.5 - $height / 2));
            }
        }

        return $reach / max($width, $height);
    }

    private static function vector(string $source, float $density): \Imagick
    {
        $picture = new \Imagick();
        $picture->setBackgroundColor('transparent');
        $picture->setResolution($density, $density);
        $picture->setFormat('svg');
        $picture->readImageBlob($source);

        return $picture;
    }

    private static function sample(\Imagick $picture): \Imagick
    {
        $sample = clone $picture;
        $sample->scaleImage(self::SAMPLE, 0);

        return $sample;
    }

    /** @return list<list<int>> */
    private static function pixels(\Imagick $picture): array
    {
        return array_chunk($picture->exportImagePixels(0, 0, $picture->getImageWidth(), $picture->getImageHeight(), 'RGBA', \Imagick::PIXEL_CHAR), 4);
    }

    private static function widest(\Imagick $frames): \Imagick
    {
        $widest = $frames->getImage();
        for ($index = 0, $count = $frames->getNumberImages(); $index < $count; ++$index) {
            $frames->setIteratorIndex($index);
            if ($frames->getImageWidth() > $widest->getImageWidth()) {
                $widest = $frames->getImage();
            }
        }

        return $widest;
    }
}
