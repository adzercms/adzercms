<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Photo;

use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Shop\Controller\PhotoController;
use AdzerCMS\Shop\Entity\Photo;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class ProductPhotos
{
    public const string VERSION = 'v';

    /** @param iterable<PhotoDisplay> $displays */
    public function __construct(
        private Photos $photos,
        private UrlGeneratorInterface $urls,
        #[AutowireIterator(PhotoDisplay::class)]
        private iterable $displays,
    ) {
    }

    #[AsTwigFunction('shop_photo')]
    public function url(string $file, bool $absolute = false): string
    {
        return $this->urls->generate(
            PhotoController::ROUTE,
            ['name' => $file, self::VERSION => $this->version()],
            $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH,
        );
    }

    public function version(): ?string
    {
        return $this->display()?->version();
    }

    public function path(string $file): ?string
    {
        $original = $this->photos->path(Photo::PLACE, $file);

        return null === $original ? null : ($this->display()?->path($original) ?? $original);
    }

    private function display(): ?PhotoDisplay
    {
        foreach ($this->displays as $display) {
            if (null !== $display->version()) {
                return $display;
            }
        }

        return null;
    }
}
