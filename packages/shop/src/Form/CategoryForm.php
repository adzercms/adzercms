<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Shop\Entity\Category;
use Symfony\Component\HttpFoundation\Request;

/** @phpstan-import-type Translations from TranslatedRecord */
final readonly class CategoryForm
{
    use SectionInput;

    /** @param Translations $translations */
    public function __construct(
        public ?Category $category,
        public string $name,
        public ?Category $parent,
        public ?string $shortName,
        public array $translations = [],
        private ?Request $request = null,
    ) {
    }

    public static function stored(?Category $category): self
    {
        return new self($category, (string) $category?->getName(), $category?->getParent(), $category?->getShortName(), $category?->getTranslations() ?? []);
    }

    /** @param list<Category> $parents */
    public static function sent(?Category $category, array $parents, Request $request, RecordLanguages $languages): self
    {
        $parent = $request->request->getString('parent');

        return new self(
            $category,
            trim($request->request->getString('name')),
            array_find($parents, static fn (Category $own): bool => (string) $own->getId() === $parent),
            trim($request->request->getString('short')) ?: null,
            $languages->sent(Category::class, $request->request->all()[RecordLanguages::FIELD] ?? null),
            $request,
        );
    }

    /** @return list<mixed> */
    public function values(): array
    {
        return [$this->name, $this->parent?->getId(), $this->shortName, $this->translations];
    }
}
