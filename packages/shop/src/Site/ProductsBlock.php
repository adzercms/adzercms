<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Values;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Category;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category as Group;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Products;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class ProductsBlock implements Block
{
    private const CATEGORIES = 'categories';
    private const CATEGORY = 'category';

    public function __construct(private Products $products, private Categories $categories)
    {
    }

    public function key(): string
    {
        return 'products';
    }

    public function label(): TranslatableInterface
    {
        return t('shop.block.products');
    }

    public function category(): Category
    {
        return Category::Offer;
    }

    public function icon(): string
    {
        return 'tag';
    }

    public function fields(): array
    {
        return [new Field(self::TITLE, t('shop.block.title')), $this->rows()];
    }

    public function template(): string
    {
        return '@Shop/site/products.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        $chosen = array_map(intval(...), array_column(Values::entries($this->rows(), $values[self::CATEGORIES] ?? ''), self::CATEGORY));

        return ['groups' => $this->products->groups([] === $chosen ? null : $chosen)];
    }

    public function schema(array $values): ?array
    {
        return null;
    }

    public function sources(): array
    {
        return [Product::class, Variant::class, Photo::class, Group::class];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return null;
    }

    private function rows(): Field
    {
        return new Field(self::CATEGORIES, t('shop.block.categories'), Type::Rows, fields: [
            new Field(self::CATEGORY, t('shop.block.category'), Type::Choice, required: true, choices: $this->choices(...)),
        ]);
    }

    /** @return array<int, TranslatableInterface> */
    private function choices(): array
    {
        $choices = [];
        foreach ($this->categories->all() as $category) {
            $choices[(int) $category->getId()] = new StaticMessage($category->getName());
        }

        return $choices;
    }
}
