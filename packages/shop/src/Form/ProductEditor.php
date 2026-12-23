<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class ProductEditor
{
    public const OWN = 'product';
    public const CATEGORY = 'category';
    public const NAME = 'name';
    public const PRICE = 'price';
    public const PHOTOS = 'photos';
    public const VARIANT = 'variant.';

    public function __construct(private EntityManagerInterface $em, private Photos $photos, private ProductSections $sections)
    {
    }

    /** @return Product|array<string, Refusal> */
    public function create(?Category $category, string $name, string $price): Product|array
    {
        $amount = self::amount($price);
        $refusals = array_filter([
            self::CATEGORY => null === $category ? new Refusal(t('shop.refusal.category')) : null,
            self::NAME => self::unnamed($name),
            self::PRICE => null === $amount ? new Refusal(t('shop.refusal.price')) : null,
        ]);
        if ([] !== $refusals || null === $category) {
            return $refusals;
        }

        $product = new Product($category, $name);
        $product->change($category, $name, null, false);
        $product->vary($amount, []);
        $product->place($this->last($category) + 1);
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    /** @return array<string, array<string, Refusal>> */
    public function save(ProductForm $form): array
    {
        $price = self::amount($form->price);
        $rows = [];
        $broken = [];
        foreach ($form->variants as $index => $row) {
            $amount = self::amount($row['price']);
            if ('' === $row['name'] || mb_strlen($row['name']) > Variant::NAME || null === $amount) {
                $broken[self::VARIANT.$index] = new Refusal(t('shop.refusal.variant', ['limit' => Variant::NAME]));
            } else {
                $rows[$index] = ['id' => ctype_digit($row['id']) ? (int) $row['id'] : null, 'name' => $row['name'], 'price' => $amount];
            }
        }

        $refusals = array_filter([self::OWN => array_filter([
            self::CATEGORY => null === $form->category ? new Refusal(t('shop.refusal.category')) : null,
            self::NAME => self::unnamed($form->name),
            self::PRICE => match (true) {
                '' !== $form->price => null === $price ? new Refusal(t('shop.refusal.price')) : null,
                [] === $form->variants => new Refusal(t('shop.refusal.unpriced')),
                default => null,
            },
            self::PHOTOS => Photos::refusal($form->added),
        ]) + $broken] + $this->sections->check($form));
        if ([] !== $refusals || null === $form->category) {
            return $refusals;
        }

        $gone = $form->product->keep($form->photos);
        $this->em->wrapInTransaction(function () use ($form, $price, $rows): void {
            $this->sections->save($form, $this->write($form, $form->category, $price, $rows));
        });
        $this->photos->drop(Photo::PLACE, $gone);

        return [];
    }

    /** @param list<int> $moved */
    public function arrange(array $moved): void
    {
        $first = [] === $moved ? null : $this->em->find(Product::class, $moved[0]);
        if (null === $first) {
            return;
        }

        Order::place($this->em->getRepository(Product::class)->findBy(['category' => $first->getCategory()], ['position' => 'ASC', 'id' => 'ASC']), $moved);
        $this->em->flush();
    }

    public function remove(Product $product): void
    {
        $gone = array_map(static fn (Photo $photo): string => $photo->getFile(), $product->getPhotos());
        $this->em->remove($product);
        $this->em->flush();
        $this->photos->drop(Photo::PLACE, $gone);
    }

    /**
     * @param array<int, array{id: ?int, name: string, price: string}> $rows
     *
     * @return array<int, Variant>
     */
    private function write(ProductForm $form, Category $category, ?string $price, array $rows): array
    {
        $product = $form->product;
        if (null === $product->getId() || $product->getCategory() !== $category) {
            $product->place($this->last($category) + 1);
        }
        $this->em->persist($product);
        $product->change($category, $form->name, '' === $form->description ? null : $form->description, $form->active);
        $variants = $product->vary($price, $rows);
        foreach ($form->added as $photo) {
            $product->show($this->photos->store($photo, Photo::PLACE, Photo::SIDE));
        }
        $this->em->flush();

        return $variants;
    }

    private static function unnamed(string $name): ?Refusal
    {
        return '' === $name || mb_strlen($name) > Product::NAME ? new Refusal(t('shop.refusal.name', ['limit' => Product::NAME])) : null;
    }

    private static function amount(string $price): ?string
    {
        $amount = Money::parse($price);

        return null !== $amount && Money::isPositive($amount) ? $amount : null;
    }

    private function last(Category $category): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('MAX(p.position)')
            ->from(Product::class, 'p')
            ->where('p.category = :category')
            ->setParameter('category', $category)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
