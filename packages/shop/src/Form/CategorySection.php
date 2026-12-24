<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Category;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface CategorySection
{
    public function key(): string;

    public function panel(CategoryForm $form): ?SectionPanel;

    /** @return array<string, Refusal> */
    public function check(CategoryForm $form): array;

    public function save(CategoryForm $form, Category $category): void;
}
