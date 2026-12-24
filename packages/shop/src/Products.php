<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Catalog\CatalogFilters;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Entity\Product;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Twig\Attribute\AsTwigFunction;

/** @phpstan-import-type Value from CatalogFilter */
final readonly class Products
{
    public const CATEGORY = 'category';
    public const STATE = 'state';
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';

    public function __construct(private EntityManagerInterface $em, private Categories $categories, private CatalogFilters $filters)
    {
    }

    /** @return list<Product> */
    public function listing(Table $table, bool $removed = false): array
    {
        $builder = $this->em->createQueryBuilder()
            ->select('p', 'c')
            ->from(Product::class, 'p')
            ->join('p.category', 'c')
            ->where($removed ? 'p.removed IS NOT NULL' : 'p.removed IS NULL');

        $term = $table->term();
        if ('' !== $term) {
            $builder->andWhere(Filter::matching($builder, $term, ['p.name']));
        }
        $category = $table->value(self::CATEGORY);
        if ('' !== $category) {
            $builder->andWhere('c.id IN (:categories)')->setParameter('categories', $this->categories->branches([(int) $category]));
        }
        $state = $table->value(self::STATE);
        if ('' !== $state) {
            $builder->andWhere('p.active = :active')->setParameter('active', self::ACTIVE === $state, Types::BOOLEAN);
        }

        $table->apply($builder);
        $builder->addOrderBy('p.id');

        return $table->paginate(self::filled($builder));
    }

    /**
     * @param list<int>|null $categories
     *
     * @return list<array{category: Category, products: non-empty-list<Product>}>
     */
    public function groups(?array $categories = null): array
    {
        if (null === $categories) {
            return self::grouped($this->active());
        }

        $groups = self::grouped($this->active(categories: $this->categories->branches($categories)));
        $ordered = [];
        foreach ($categories as $id) {
            foreach ($groups as $index => $group) {
                if (array_any($group['category']->path(), static fn (Category $step): bool => $step->getId() === $id)) {
                    $ordered[$index] ??= $group;
                }
            }
        }

        return array_values($ordered);
    }

    /**
     * @param list<Product> $products
     *
     * @return list<array{category: Category, products: non-empty-list<Product>}>
     */
    public static function grouped(array $products): array
    {
        $groups = [];
        foreach ($products as $product) {
            $category = $product->getCategory();
            $groups[(int) $category->getId()] ??= ['category' => $category, 'products' => []];
            $groups[(int) $category->getId()]['products'][] = $product;
        }

        return array_values($groups);
    }

    /**
     * @param list<int>|null       $categories
     * @param array<string, Value> $values
     *
     * @return list<array{category: ?Category, products: non-empty-list<Product>}>
     */
    public function catalog(Table $table, ?Category $category, ?array $categories, array $values): array
    {
        $builder = $this->shown(categories: $categories);
        $ordered = $this->filters->narrow($builder, $values) || $this->filters->settle($builder, $values);
        $products = $table->paginate(self::filled(self::placed($builder)));

        return $ordered && [] !== $products ? [['category' => $category, 'products' => $products]] : self::grouped($products);
    }

    /**
     * @param list<int>|null       $categories
     * @param array<string, Value> $values
     */
    public function selection(?array $categories = null, array $values = []): QueryBuilder
    {
        $builder = $this->shown(categories: $categories);
        $this->filters->narrow($builder, $values);

        return $builder;
    }

    /**
     * @param list<int>|null $ids
     * @param list<int>|null $categories
     *
     * @return list<Product>
     */
    public function active(?array $ids = null, ?array $categories = null): array
    {
        return self::filled(self::placed($this->shown($ids, $categories)))->getResult();
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Product>
     */
    public function ranked(array $ids): array
    {
        $ranks = array_flip($ids);
        $products = [] === $ids ? [] : $this->active($ids);
        usort($products, static fn (Product $left, Product $right): int => $ranks[(int) $left->getId()] <=> $ranks[(int) $right->getId()]);

        return $products;
    }

    /**
     * @param class-string $record
     *
     * @return list<Product>
     */
    public function kept(string $record, string $moment, User $user, Table $table): array
    {
        return $table->paginate(self::filled($this->shown()
            ->join($record, 'kept', 'WITH', 'kept.product = p AND kept.user = :user')
            ->setParameter('user', $user)
            ->orderBy('kept.'.$moment, 'DESC')
            ->addOrderBy('p.id', 'DESC')));
    }

    /**
     * @param list<int>|null $ids
     * @param list<int>|null $categories
     */
    private function shown(?array $ids = null, ?array $categories = null): QueryBuilder
    {
        $builder = $this->em->createQueryBuilder()
            ->select('p', 'c')
            ->from(Product::class, CatalogFilter::PRODUCT)
            ->join('p.category', CatalogFilter::CATEGORY)
            ->where('p.active = true');
        if (null !== $ids) {
            $builder->andWhere('p.id IN (:ids)')->setParameter('ids', $ids);
        }
        if (null !== $categories) {
            $builder->andWhere('c.id IN (:categories)')->setParameter('categories', $categories);
        }

        return $builder;
    }

    private static function placed(QueryBuilder $builder): QueryBuilder
    {
        return $builder
            ->addOrderBy('c.position')->addOrderBy('c.id')
            ->addOrderBy('p.position')->addOrderBy('p.id');
    }

    /** @return Query<null, Product> */
    private static function filled(QueryBuilder $builder): Query
    {
        return $builder->getQuery()
            ->setFetchMode(Product::class, 'variants', ClassMetadata::FETCH_EAGER)
            ->setFetchMode(Product::class, 'photos', ClassMetadata::FETCH_EAGER);
    }

    /** @return list<Product> */
    #[AsTwigFunction('shop_products')]
    public function first(int $limit): array
    {
        return self::filled(self::placed($this->shown())->setMaxResults($limit))->getResult();
    }

    /**
     * @param array<OrderItem> $items
     *
     * @return array<int, Product>
     */
    #[AsTwigFunction('shop_item_products')]
    public function ofItems(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $id = $item->getProduct()?->getId();
            if (null !== $id) {
                $ids[$id] = $id;
            }
        }

        $products = [];
        foreach ([] === $ids ? [] : $this->active(array_values($ids)) as $product) {
            $products[(int) $product->getId()] = $product;
        }

        return $products;
    }

    /**
     * @param list<int>|null $ids
     *
     * @return array<int, string>
     */
    public function names(?array $ids = null): array
    {
        $builder = $this->em->createQueryBuilder()
            ->select('p.id', 'p.name')
            ->from(Product::class, 'p')
            ->where('p.active = true')
            ->orderBy('p.id');
        if (null !== $ids) {
            $builder->andWhere('p.id IN (:ids)')->setParameter('ids', $ids);
        }

        $names = [];
        foreach ($builder->getQuery()->getArrayResult() as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /** @return array{products: int, categories: int} */
    public function counts(): array
    {
        return [
            'products' => $this->em->getRepository(Product::class)->count(['removed' => null]),
            'categories' => $this->em->getRepository(Category::class)->count(),
        ];
    }

    public function removed(): int
    {
        return (int) $this->em->createQueryBuilder()->select('COUNT(p.id)')->from(Product::class, 'p')->where('p.removed IS NOT NULL')->getQuery()->getSingleScalarResult();
    }
}
