<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
use Doctrine\DBAL\LockMode;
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
        private StaleGuard $guard,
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
        return $this->em->wrapInTransaction(fn (): Category|array => $this->apply($form));
    }

    /** @return Category|array<string, array<string, Refusal>> */
    private function apply(CategoryForm $form): Category|array
    {
        $stale = $this->stale($form);
        if (null !== $stale) {
            return [self::OWN => [StaleGuard::FIELD => $stale]];
        }

        $refusals = [self::OWN => $this->categories->check($form->category, $form->name, $form->parent)];
        foreach ($this->sections as $section) {
            $refusals[$section->key()] = $section->check($form);
        }
        $refusals = array_filter($refusals);
        if ([] !== $refusals) {
            return $refusals;
        }

        $category = $this->categories->store($form->category, $form->name, $form->parent);
        foreach ($this->sections as $section) {
            $section->save($form, $category);
        }

        return $category;
    }

    private function stale(CategoryForm $form): ?Refusal
    {
        if (null === $form->category) {
            return null;
        }
        $this->em->refresh($form->category, LockMode::PESSIMISTIC_WRITE);

        return $form->isSent() ? $this->guard->refusal($this->stored($form->category)) : null;
    }
}
