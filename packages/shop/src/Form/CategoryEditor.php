<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Sale\Prices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class CategoryEditor
{
    public const OWN = 'category';

    /** @param iterable<CategorySection> $sections */
    public function __construct(
        private EntityManagerInterface $em,
        private Categories $categories,
        #[AutowireIterator(CategorySection::class)]
        private iterable $sections,
        private GuardedSave $saves,
        private Prices $prices,
        private RecordLanguages $languages,
    ) {
    }

    public function stored(Category $category): Stored
    {
        $values = [self::OWN => CategoryForm::stored($category)->values()];
        foreach ($this->sections as $section) {
            $values[$section->key()] = $section->stored($category);
        }

        return new Stored('shop_category/'.$category->getId(), $values);
    }

    /** @return array<string, SectionPanel> */
    public function panels(CategoryForm $form): array
    {
        $panels = [];
        foreach ($this->sections as $section) {
            $panel = $section->panel($form);
            if (null !== $panel) {
                $panels[$section->key()] = $panel;
            }
        }

        return $panels;
    }

    /** @return Category|array<string, array<string, Refusal>> */
    public function save(CategoryForm $form): Category|array
    {
        $category = $form->category;
        $apply = fn (): Category|array => $this->apply($form);
        $saved = null === $category
            ? $this->em->wrapInTransaction($apply)
            : $this->saves->record($category, $form->isSent() ? fn (): Stored => $this->stored($category) : null, $apply);

        return $saved instanceof Refusal ? [self::OWN => [StaleGuard::FIELD => $saved]] : $saved;
    }

    /** @return Category|array<string, array<string, Refusal>> */
    private function apply(CategoryForm $form): Category|array
    {
        $refusals = [self::OWN => $this->categories->check($form->category, $form->name, $form->parent, $form->shortName) + $this->languages->refusals(Category::class, $form->translations)];
        foreach ($this->sections as $section) {
            $refusals[$section->key()] = $section->check($form);
        }
        $refusals = array_filter($refusals);
        if ([] !== $refusals) {
            return $refusals;
        }

        $moved = null !== $form->category && $form->category->getParent() !== $form->parent;
        $category = $this->categories->store($form->category, $form->name, $form->parent, $form->shortName);
        $category->translate($form->translations);
        foreach ($this->sections as $section) {
            $section->save($form, $category);
        }
        if ($moved) {
            $this->prices->recount();
        }

        return $category;
    }
}
