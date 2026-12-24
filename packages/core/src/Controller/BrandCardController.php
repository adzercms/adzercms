<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Controller;

use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Raster;
use AdzerCMS\Core\Site\Hosts;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class BrandCardController
{
    public const LOGO_WIDTH = 960;
    public const LOGO_HEIGHT = 420;

    public function __construct(
        private Brand $brand,
    ) {
    }

    #[Route('/brand.png', name: Brand::CARD, defaults: [Hosts::ROLE => Hosts::SHARED], methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $logo = $this->brand->cardLogo() ?? throw new NotFoundHttpException();
        $response = new Response(headers: ['Content-Type' => 'image/png']);
        $response->setLastModified(new \DateTimeImmutable('@'.(int) filemtime($logo)));
        $response->headers->addCacheControlDirective('no-cache');
        if ($response->isNotModified($request)) {
            return $response;
        }

        $picture = Raster::of($logo, self::LOGO_WIDTH, self::LOGO_HEIGHT);
        $background = Raster::contrast($picture);

        return $response->setContent((string) ImageManager::usingDriver(Driver::class)->decode($picture)
            ->scaleDown(self::LOGO_WIDTH, self::LOGO_HEIGHT)
            ->fillTransparentAreas($background)
            ->containDown(Photos::CARD_WIDTH, Photos::CARD_HEIGHT, $background)
            ->encode(new PngEncoder()));
    }
}
