<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Seo\SourceChanges;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\OffersChanged;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Prices
{
    /** @param iterable<ProductDiscount> $discounts */
    public function __construct(
        #[AutowireIterator(ProductDiscount::class)]
        private iterable $discounts,
        private EntityManagerInterface $em,
        private EventDispatcherInterface $events,
    ) {
    }

    public function recount(?Product $product = null): int
    {
        return $this->em->wrapInTransaction(function () use ($product): int {
            $this->em->flush();
            $products = $this->locked(Product::class, ['id', 'category_id', 'price', 'lowest'], 'id', $product);
            $variants = [];
            foreach ($this->locked(Variant::class, ['id', 'product_id', 'price', 'discounted'], 'product_id', $product) as $row) {
                $variants[(int) $row['product_id']][] = $row;
            }

            $prices = $this->discounted(self::tags($products, $variants));
            $changed = 0;
            $keys = [];
            foreach ($products as $row) {
                $own = $variants[(int) $row['id']] ?? [];
                if ($this->store($row, $own, $prices)) {
                    ++$changed;
                    array_push($keys, ...self::keys((int) $row['id'], $own));
                }
            }
            if ([] !== $keys) {
                SourceChanges::touch($this->em, Product::class);
                $this->events->dispatch(new OffersChanged($keys));
            }

            return $changed;
        });
    }

    /**
     * @param list<array<string, mixed>> $variants
     *
     * @return non-empty-list<string>
     */
    private static function keys(int $product, array $variants): array
    {
        return [] === $variants ? [Offer::join($product, null)] : array_map(static fn (array $variant): string => Offer::join($product, (int) $variant['id']), $variants);
    }

    /**
     * @param class-string           $entity
     * @param non-empty-list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function locked(string $entity, array $columns, string $owner, ?Product $product): array
    {
        $rows = $this->em->getConnection()->createQueryBuilder()->select(...$columns)->from($this->em->getClassMetadata($entity)->getTableName())->orderBy('id')->forUpdate();
        if (null !== $product) {
            $rows->where($owner.' = :product')->setParameter('product', $product->getId());
        }

        return $rows->executeQuery()->fetchAllAssociative();
    }

    /**
     * @param list<array<string, mixed>>             $products
     * @param array<int, list<array<string, mixed>>> $variants
     *
     * @return array<int|string, PriceTag>
     */
    private static function tags(array $products, array $variants): array
    {
        $tags = [];
        foreach ($products as $row) {
            $id = (int) $row['id'];
            $own = array_map(
                static fn (array $position): PriceTag => new PriceTag($id, isset($position['id']) ? (int) $position['id'] : null, (int) $row['category_id'], (string) $position['price']),
                $variants[$id] ?? (null === $row['price'] ? [] : [['price' => $row['price']]]),
            );
            foreach ($own as $tag) {
                $tags[$tag->key()] = $tag;
            }
        }

        return $tags;
    }

    /**
     * @param array<int|string, PriceTag> $tags
     *
     * @return array<int|string, string>
     */
    private function discounted(array $tags): array
    {
        $listed = array_values($tags);
        if ([] === $listed) {
            return [];
        }

        $prices = [];
        foreach ($this->discounts as $discount) {
            foreach ($discount->prices($listed) as $key => $price) {
                if (Money::isPositive($price) && -1 === Money::compare($price, $prices[$key] ?? $tags[$key]->price)) {
                    $prices[$key] = Money::normalize($price);
                }
            }
        }

        return $prices;
    }

    /**
     * @param array<string, mixed>       $product
     * @param list<array<string, mixed>> $variants
     * @param array<int|string, string>  $prices
     */
    private function store(array $product, array $variants, array $prices): bool
    {
        $id = (int) $product['id'];
        $changed = false;
        $lowest = [] === $variants ? $prices[$id] ?? $product['price'] ?? '0' : null;
        foreach ($variants as $variant) {
            $price = $prices[Offer::join($id, (int) $variant['id'])] ?? null;
            if ($price !== $variant['discounted']) {
                $this->write(Variant::class, (int) $variant['id'], ['discounted' => $price]);
                $changed = true;
            }
            $price ??= (string) $variant['price'];
            $lowest = Money::least($lowest ?? $price, $price);
        }
        if (0 !== Money::compare((string) $lowest, (string) $product['lowest'])) {
            $this->write(Product::class, $id, ['lowest' => $lowest]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param class-string         $entity
     * @param array<string, mixed> $values
     */
    private function write(string $entity, int $id, array $values): void
    {
        $this->em->getConnection()->update($this->em->getClassMetadata($entity)->getTableName(), $values, ['id' => $id]);
        $held = $this->em->getUnitOfWork()->tryGetById($id, $entity);
        if (false !== $held) {
            $this->em->refresh($held);
        }
    }
}
