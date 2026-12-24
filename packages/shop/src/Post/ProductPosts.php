<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Post;

use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Posts\PostSource;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Photo\ProductPhotos;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// ACMS-SHOP-0327
final readonly class ProductPosts implements PostSource
{
    public const string KEY = 'shop';

    public function __construct(private EntityManagerInterface $em, private ProductPhotos $photos, private UrlGeneratorInterface $urls)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function post(string $record): ?Post
    {
        $product = $this->em->find(Product::class, (int) $record);
        if (null === $product || !$product->isActive()) {
            return null;
        }

        return new Post(
            $product->getName(),
            (string) $product->getDescription(),
            $this->urls->generate(StorefrontController::PRODUCT, ['id' => $product->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            array_values(array_filter(array_map(fn (Photo $photo): ?string => $this->photos->path($photo->getFile()), $product->getPhotos()))),
        );
    }
}
