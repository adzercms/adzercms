<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class Categories
{
    public const NAME = 'name';
    public const PARENT = 'parent';
    public const SHORT = 'short';

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<array{category: Category, products: int}> */
    public function listing(Table $table): array
    {
        $builder = $this->em->createQueryBuilder()
            ->select('c AS category', 'COUNT(p.id) AS products')
            ->from(Category::class, 'c')
            ->leftJoin(Product::class, 'p', 'WITH', 'p.category = c AND p.removed IS NULL')
            ->groupBy('c.id');
        $table->total(\count($this->all()));
        $table->apply($builder);

        return array_map(
            static fn (array $row): array => ['category' => $row['category'], 'products' => (int) $row['products']],
            $builder->addOrderBy('c.id')->setMaxResults($table->size)->setFirstResult($table->offset())->getQuery()->getResult(),
        );
    }

    /** @return list<Category> */
    public function all(): array
    {
        return $this->em->getRepository(Category::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array<int, string> */
    public function titles(): array
    {
        $titles = [];
        foreach ($this->all() as $category) {
            $titles[(int) $category->getId()] = $category->title();
        }

        return $titles;
    }

    /** @return list<Category> */
    public function parents(?Category $category): array
    {
        return array_values(array_filter($this->all(), static fn (Category $parent): bool => null === $category || !$parent->within($category)));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function branches(array $ids): array
    {
        $branches = [];
        foreach ($this->all() as $category) {
            if (array_any($category->path(), static fn (Category $step): bool => \in_array($step->getId(), $ids, true))) {
                $branches[] = (int) $category->getId();
            }
        }

        return $branches;
    }

    /** @return array<int, Category> */
    public function showcase(): array
    {
        $filled = array_map(intval(...), $this->em->createQueryBuilder()
            ->select('DISTINCT IDENTITY(p.category)')
            ->from(Product::class, 'p')
            ->where('p.active = true')
            ->getQuery()->getSingleColumnResult());

        $all = [];
        $shown = [];
        foreach ($this->all() as $category) {
            $all[(int) $category->getId()] = $category;
            if (\in_array($category->getId(), $filled, true)) {
                foreach ($category->path() as $step) {
                    $shown[(int) $step->getId()] = true;
                }
            }
        }

        return array_intersect_key($all, $shown);
    }

    /**
     * @param array<int, Category> $shown
     *
     * @return array<int, Category>
     */
    public function nested(array $shown, ?Category $category): array
    {
        $nested = array_filter($shown, static fn (Category $one): bool => $one->getParent() === $category);
        $only = 1 === \count($nested) ? $nested[array_key_first($nested)] : null;
        if (null === $only || (null !== $category && $this->em->getRepository(Product::class)->count(['category' => $category, 'active' => true]) > 0)) {
            return $nested;
        }
        $deeper = $this->nested($shown, $only);

        return [] === $deeper ? $nested : $deeper;
    }

    public function save(?Category $category, string $name, ?Category $parent = null, ?string $shortName = null): Category|Refusal
    {
        $name = trim($name);
        $refusals = $this->check($category, $name, $parent, $shortName);

        return [] === $refusals ? $this->store($category, $name, $parent, $shortName) : $refusals[array_key_first($refusals)];
    }

    /** @return array<string, Refusal> */
    public function check(?Category $category, string $name, ?Category $parent, ?string $shortName): array
    {
        return array_filter([
            self::SHORT => mb_strlen((string) $shortName) > Category::SHORT ? new Refusal(t('shop.refusal.category_short', ['limit' => Category::SHORT])) : null,
            self::NAME => '' === $name || mb_strlen($name) > Category::NAME ? new Refusal(t('shop.refusal.category_name', ['limit' => Category::NAME])) : null,
            self::PARENT => null !== $category && true === $parent?->within($category) ? new Refusal(t('shop.refusal.category_parent', ['name' => $category->getName()])) : null,
        ]);
    }

    public function store(?Category $category, string $name, ?Category $parent, ?string $shortName): Category
    {
        $moved = null === $category || $category->getParent() !== $parent;
        $category ??= new Category($name);
        $category->change($name, $parent, $shortName);

        $this->em->wrapInTransaction(function () use ($category, $moved): void {
            if ($moved) {
                $category->place($this->last() + 1);
                $this->em->persist($category);
                $this->em->flush();
                $this->number();
            }
        });

        return $category;
    }

    /** @param list<int> $moved */
    public function arrange(array $moved): void
    {
        Order::place($this->all(), $moved, static fn (Category $category): ?Category => $category->getParent());
        $this->number();
        $this->em->flush();
    }

    public function remove(Category $category): ?Refusal
    {
        if (null !== $this->em->getRepository(Category::class)->findOneBy(['parent' => $category])) {
            return new Refusal(t('shop.refusal.category_nested', ['name' => $category->getName()]));
        }
        $products = $this->em->getRepository(Product::class);
        if (null !== $products->findOneBy(['category' => $category, 'removed' => null])) {
            return new Refusal(t('shop.refusal.category_filled', ['name' => $category->getName()]));
        }
        if (null !== $products->findOneBy(['category' => $category])) {
            return new Refusal(t('shop.refusal.category_removed', ['name' => $category->getName()]));
        }

        $this->em->remove($category);
        $this->em->flush();

        return null;
    }

    private function last(): int
    {
        return (int) $this->em->createQueryBuilder()->select('MAX(c.position)')->from(Category::class, 'c')->getQuery()->getSingleScalarResult();
    }

    private function number(): void
    {
        $nested = [];
        foreach ($this->all() as $category) {
            $nested[(int) $category->getParent()?->getId()][] = $category;
        }
        foreach ($nested as $parent => $siblings) {
            usort($siblings, static fn (Category $left, Category $right): int => $left->getPosition() <=> $right->getPosition());
            $nested[$parent] = $siblings;
        }

        $position = 0;
        $queue = $nested[0] ?? [];
        while ([] !== $queue) {
            $category = array_shift($queue);
            $category->place(++$position);
            array_unshift($queue, ...$nested[(int) $category->getId()] ?? []);
        }
    }
}
