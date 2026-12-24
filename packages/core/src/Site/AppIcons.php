<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Core\Photo\Renditions;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Images;
use AdzerCMS\Core\Setting\Raster;
use Intervention\Image\Color;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class AppIcons
{
    public const ROUTE = 'site_app_icon';

    private const PLACE = 'app-icon';
    private const SAFE = 0.4;

    public function __construct(
        private Brand $brand,
        private Renditions $renditions,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function version(): ?string
    {
        return $this->brand->iconVersion();
    }

    public function address(AppIcon $icon): ?string
    {
        $version = $this->version();

        return null === $version ? null : $this->urls->generate(self::ROUTE, ['icon' => $icon->value, Images::VERSION => $version]);
    }

    public function path(AppIcon $icon): ?string
    {
        $source = $this->brand->iconFile();
        $version = $this->version();

        return null === $source || null === $version
            ? null
            : $this->renditions->path(self::PLACE, $version, $icon->value.'.png', static fn (): string => self::drawn($source, $icon));
    }

    private static function drawn(string $source, AppIcon $icon): string
    {
        $side = $icon->side();
        $picture = Raster::of($source, $side, $side);
        if (!$icon->masked()) {
            return (string) ImageManager::usingDriver(Driver::class)->decode($picture)
                ->contain($side, $side, Color::transparent())
                ->encode(new PngEncoder());
        }

        $field = Raster::field($picture);
        $fitted = (int) round($side * self::SAFE / max(self::SAFE, Raster::reach($picture, $field)));

        return (string) ImageManager::usingDriver(Driver::class)->decode($picture)
            ->scale($fitted, $fitted)
            ->fillTransparentAreas($field)
            ->resizeCanvas($side, $side, $field)
            ->encode(new PngEncoder());
    }
}
