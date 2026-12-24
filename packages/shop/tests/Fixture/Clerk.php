<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductText;
use AdzerCMS\Shop\Form\TextComposer;
use Symfony\Component\Translation\StaticMessage;

final class Clerk implements TextComposer
{
    public const SENIOR = 'shop.clerk.senior';
    public const JUNIOR = 'shop.clerk.junior';
    public const REFUSAL = 'Enter the price';

    public function __construct(private readonly string $name)
    {
    }

    public function compose(ProductForm $form, ProductText $text): string|Refusal
    {
        return '' === $form->price ? new Refusal(new StaticMessage(self::REFUSAL)) : implode(' ', [$form->category?->getName(), $form->price, $text->value, $this->name]);
    }
}
