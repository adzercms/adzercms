<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Form\CategoryForm;
use AdzerCMS\Shop\Form\CategorySection;
use AdzerCMS\Shop\Form\SectionPanel;
use Symfony\Component\Translation\StaticMessage;

final class Shelves implements CategorySection
{
    public const KEY = 'shelves';
    public const TITLE = 'Shelf';
    public const REFUSAL = 'A shelf is a number';

    public bool $ready = false;

    /** @var array<int, string> */
    public array $saved = [];

    public function key(): string
    {
        return self::KEY;
    }

    public function stored(Category $category): array
    {
        return [$this->saved[(int) $category->getId()] ?? ''];
    }

    public function panel(CategoryForm $form): ?SectionPanel
    {
        return $this->ready ? new SectionPanel(
            new StaticMessage(self::TITLE),
            '@Theme/_filter_field.html.twig',
            ['filter' => Filter::text(self::KEY.'[number]', new StaticMessage($form->name)), 'value' => self::number($form) ?? $this->saved[(int) $form->category?->getId()] ?? ''],
        ) : null;
    }

    public function check(CategoryForm $form): array
    {
        return $this->ready && !ctype_digit((string) self::number($form)) ? ['number' => new Refusal(new StaticMessage(self::REFUSAL))] : [];
    }

    public function save(CategoryForm $form, Category $category): void
    {
        $this->saved[(int) $category->getId()] = (string) self::number($form);
    }

    private static function number(CategoryForm $form): ?string
    {
        $number = $form->input(self::KEY)['number'] ?? null;

        return \is_string($number) ? $number : null;
    }
}
