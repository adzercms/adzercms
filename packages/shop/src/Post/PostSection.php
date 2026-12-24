<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Post;

use AdzerCMS\Posts\Publications;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductSection;
use AdzerCMS\Shop\Form\SectionPanel;

use function Symfony\Component\Translation\t;

final readonly class PostSection implements ProductSection
{
    public const string KEY = 'posts';
    public const string MARK = 'mark';

    public function __construct(private Publications $publications, private ProductPosts $posts)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function stored(Product $product): array
    {
        return [];
    }

    public function panel(ProductForm $form): ?SectionPanel
    {
        $channels = $this->publications->unpublished($this->posts, (string) $form->product->getId());

        return [] === $channels ? null : new SectionPanel(t('posts.menu'), '@Posts/_mark.html.twig', [
            'channels' => $channels,
            'name' => self::KEY.'['.self::MARK.']',
            'on' => $form->isSent() ? self::marked($form) : !$form->product->isActive(),
        ]);
    }

    public function check(ProductForm $form): array
    {
        return [];
    }

    public function save(ProductForm $form, array $variants): void
    {
        if ($form->active && self::marked($form)) {
            $this->publications->submit($this->posts, (string) $form->product->getId());
        }
    }

    private static function marked(ProductForm $form): bool
    {
        return null !== ($form->input(self::KEY)[self::MARK] ?? null);
    }
}
