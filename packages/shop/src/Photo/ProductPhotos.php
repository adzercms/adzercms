<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Photo;

use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Photo\Renditions;
use AdzerCMS\Shop\Controller\PhotoController;
use AdzerCMS\Shop\Entity\Photo;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

#[AsEntityListener(event: Events::postRemove, method: 'removed', entity: Photo::class)]
final readonly class ProductPhotos
{
    public const string VERSION = 'v';
    public const string WIDTH = 'w';
    private const int THUMBNAIL = 160;
    private const array WIDTHS = [self::THUMBNAIL, 320, 640, 960];
    private const string SIZED = 'shop-sized';
    private const string PLAIN = 'plain';

    /** @param iterable<PhotoDisplay> $displays */
    public function __construct(
        private Photos $photos,
        private Renditions $renditions,
        private UrlGeneratorInterface $urls,
        #[AutowireIterator(PhotoDisplay::class)]
        private iterable $displays,
    ) {
    }

    #[AsTwigFunction('shop_photo')]
    public function url(string $file, bool $absolute = false): string
    {
        return $this->address($file, null, $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    #[AsTwigFunction('shop_photo_thumbnail')]
    public function thumbnail(string $file): string
    {
        return $this->address($file, self::THUMBNAIL);
    }

    #[AsTwigFunction('shop_photo_set')]
    public function set(string $file): string
    {
        $candidates = array_map(fn (int $width): string => $this->address($file, $width).' '.$width.'w', self::WIDTHS);

        return implode(', ', [...$candidates, $this->address($file).' '.Photo::SIDE.'w']);
    }

    public function address(string $file, ?int $width = null, int $reference = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        return $this->urls->generate(PhotoController::ROUTE, ['name' => $file, self::VERSION => $this->version(), self::WIDTH => $width], $reference);
    }

    public static function width(string $asked): ?int
    {
        return array_find(self::WIDTHS, static fn (int $width): bool => (string) $width === $asked);
    }

    public function version(): ?string
    {
        return $this->display()?->version();
    }

    public function path(string $file, ?int $width = null): ?string
    {
        $original = $this->photos->path(Photo::PLACE, $file);
        if (null === $original) {
            return null;
        }

        $shown = fn (): string => $this->display()?->path($original) ?? $original;

        return null === $width
            ? $shown()
            : $this->renditions->path(self::SIZED, $this->version() ?? self::PLAIN, self::sized($file, $width), static fn (): string => Photos::narrowed($shown(), $width));
    }

    public function removed(Photo $photo): void
    {
        foreach (self::WIDTHS as $width) {
            $this->renditions->drop(self::SIZED, self::sized($photo->getFile(), $width));
        }
    }

    private static function sized(string $file, int $width): string
    {
        return $width.'/'.$file;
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
