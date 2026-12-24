<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Ui\Titled;
use AdzerCMS\Shop\Entity\Product;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum ProductText: string implements Titled
{
    case Name = 'name';
    case Description = 'description';

    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::Name => t('shop.column.name'),
            self::Description => t('shop.field.description'),
        };
    }

    public function limit(): ?int
    {
        return Product::translated()[$this->value];
    }

    public function of(ProductForm $form): string
    {
        return match ($this) {
            self::Name => $form->name,
            self::Description => $form->description,
        };
    }
}
