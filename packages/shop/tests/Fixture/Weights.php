<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductSection;
use AdzerCMS\Shop\Form\SectionPanel;
use AdzerCMS\Shop\Place\Places;
use AdzerCMS\Shop\Place\ProductCards;
use AdzerCMS\Shop\Place\ProductRows;
use AdzerCMS\Shop\Place\ProductSchema;
use Symfony\Component\Translation\StaticMessage;

final class Weights implements ProductSection, ProductCards, ProductRows, ProductSchema, Fragment
{
    public const NOTE = 'Weigh it';
    public const KEY = 'weights';
    public const REFUSAL = 'An active product has a weight';
    public const TITLE = 'Weight';
    private const FIELD = '@Theme/_filter_field.html.twig';

    public bool $ready = false;
    public string $place = Places::PRODUCT;

    /** @var array<string, string> */
    public array $saved = [];

    /** @var list<int> */
    public array $asked = [];

    public function key(): string
    {
        return self::KEY;
    }

    public function stored(Product $product): array
    {
        return $this->saved;
    }

    public function panel(ProductForm $form): ?SectionPanel
    {
        $input = $form->input(self::KEY);

        return $this->ready ? new SectionPanel(
            new StaticMessage(self::TITLE),
            self::FIELD,
            ['filter' => Filter::text(self::KEY.'[all]', new StaticMessage((string) $form->category?->getName())), 'value' => $input['all'] ?? 'stored'],
            self::FIELD,
        ) : null;
    }

    public function check(ProductForm $form): array
    {
        return $this->ready && $form->active && '' === ($form->input(self::KEY)['all'] ?? '') ? ['all' => new Refusal(new StaticMessage(self::REFUSAL))] : [];
    }

    public function save(ProductForm $form, array $variants): void
    {
        foreach ($variants as $index => $variant) {
            $this->saved[$variant->getId().' '.$variant->getName()] = $form->input(self::KEY)['variants'][$index] ?? '';
        }
    }

    public function parts(array $products): array
    {
        $this->asked[] = \count($products);

        return $this->ready ? [(int) $products[0]->getId() => self::part('card')] : [];
    }

    public function notes(array $products): array
    {
        $this->asked[] = \count($products);

        return $this->ready ? [(int) $products[0]->getId() => new StaticMessage(self::NOTE)] : [];
    }

    public function properties(Product $product): array
    {
        return $this->ready ? ['name' => 'alien', 'weight' => $product->getName()] : [];
    }

    public function place(): string
    {
        return $this->place;
    }

    public function fragment(?int $subject): ?array
    {
        return $this->ready ? self::part($this->place.' '.$subject) : null;
    }

    /** @return array{template: string, context: array<string, mixed>} */
    public static function part(string $name): array
    {
        return ['template' => self::FIELD, 'context' => ['filter' => Filter::text('part', new StaticMessage($name)), 'value' => $name]];
    }
}
