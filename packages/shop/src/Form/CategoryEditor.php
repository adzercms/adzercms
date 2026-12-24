<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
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
    ) {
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
        $refusals = [self::OWN => $this->categories->check($form->category, $form->name, $form->parent)];
        foreach ($this->sections as $section) {
            $refusals[$section->key()] = $section->check($form);
        }
        $refusals = array_filter($refusals);

        return [] !== $refusals ? $refusals : $this->em->wrapInTransaction(function () use ($form): Category {
            $category = $this->categories->store($form->category, $form->name, $form->parent);
            foreach ($this->sections as $section) {
                $section->save($form, $category);
            }

            return $category;
        });
    }
}
