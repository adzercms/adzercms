<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Shop\Entity\Category;
use Symfony\Component\HttpFoundation\Request;

final readonly class CategoryForm
{
    use SectionInput;

    public function __construct(
        public ?Category $category,
        public string $name,
        public ?Category $parent,
        public ?string $shortName,
        private ?Request $request = null,
    ) {
    }

    public static function stored(?Category $category): self
    {
        return new self($category, (string) $category?->getName(), $category?->getParent(), $category?->getShortName());
    }

    /** @param list<Category> $parents */
    public static function sent(?Category $category, array $parents, Request $request): self
    {
        $parent = $request->request->getString('parent');

        return new self(
            $category,
            trim($request->request->getString('name')),
            array_find($parents, static fn (Category $own): bool => (string) $own->getId() === $parent),
            trim($request->request->getString('short')) ?: null,
            $request,
        );
    }

    /** @return list<mixed> */
    public function values(): array
    {
        return [$this->name, $this->parent?->getId(), $this->shortName];
    }
}
