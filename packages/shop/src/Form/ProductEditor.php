<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Gtin;
use AdzerCMS\Shop\OffersChanged;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use AdzerCMS\Shop\Sale\Prices;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\Translation\t;

final readonly class ProductEditor
{
    public const OWN = 'product';
    public const CATEGORY = 'category';
    public const NAME = 'name';
    public const PRICE = 'price';
    public const PHOTOS = 'photos';
    public const VARIANT = 'variant.';

    public function __construct(
        private EntityManagerInterface $em,
        private Photos $photos,
        private ProductSections $sections,
        private RecordLanguages $languages,
        private GuardedSave $saves,
        private Prices $prices,
        private Orders $orders,
        private EventDispatcherInterface $events,
    ) {
    }

    public function stored(Product $product): Stored
    {
        return new Stored('shop_product/'.$product->getId(), [self::OWN => ProductForm::stored($product)->values()] + $this->sections->stored($product));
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
        $this->em->wrapInTransaction(function () use ($product): void {
            $this->em->persist($product);
            $this->em->flush();
            $this->prices->recount($product);
        });

        return $product;
    }

    /** @return array<string, array<string, Refusal>> */
    public function save(ProductForm $form): array
    {
        $product = $form->product;
        $id = $product->getId();
        $apply = fn (): array => $this->apply($form);
        $saved = null === $id
            ? $this->em->wrapInTransaction($apply)
            : $this->saves->record($product, $form->isSent() ? fn (): Stored => $this->stored($product) : null, $apply, 'admin_shop_product', ['id' => $id]);

        return $saved instanceof Refusal ? [self::OWN => [StaleGuard::FIELD => $saved]] : $saved;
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
        $this->saves->record($product, null, function () use ($product): void {
            $product->remove();
            $this->events->dispatch(new OffersChanged(self::keys($product)));
        });
    }

    public function restore(Product $product): void
    {
        $this->saves->record($product, null, $product->restore(...));
    }

    public function purge(Product $product): ?Refusal
    {
        return $this->saves->record($product, null, function () use ($product): ?Refusal {
            $refusal = match (true) {
                null === $product->getRemoved() => new Refusal(t('shop.refusal.product_restored', ['name' => $product->getName()])),
                $this->orders->ordered($product) => new Refusal(t('shop.refusal.product_ordered', ['name' => $product->getName()])),
                default => null,
            };
            if (null === $refusal) {
                $this->em->remove($product);
            }

            return $refusal;
        });
    }

    /** @return non-empty-list<string> */
    private static function keys(Product $product): array
    {
        return [(string) $product->getId(), ...array_map(static fn (Offer $offer): string => $offer->key(), Offers::positions($product))];
    }

    /** @return array<string, array<string, Refusal>> */
    private function apply(ProductForm $form): array
    {
        if (null !== $form->product->getRemoved()) {
            return [self::OWN => [StaleGuard::FIELD => new Refusal(t('shop.refusal.product_removed', ['name' => $form->product->getName()]))]];
        }

        $price = self::amount($form->price);
        $rows = [];
        $broken = [];
        foreach ($form->variants as $index => $row) {
            $broken += $this->languages->refusals(Variant::class, $row['translations'] ?? [], self::VARIANT.$index);
            $broken += self::unpacked($row['barcode'] ?? '', $row['parcel'] ?? [], self::VARIANT.$index.'.');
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
            ProductForm::BRAND => mb_strlen($form->brand) > Product::BRAND ? new Refusal(t('shop.refusal.brand', ['limit' => Product::BRAND])) : null,
            self::PHOTOS => Photos::refusal($form->photos->added),
        ]) + self::unpacked($form->barcode, $form->parcel) + $broken + $this->languages->refusals(Product::class, $form->translations)] + $this->sections->check($form));
        if ([] !== $refusals || null === $form->category) {
            return $refusals;
        }

        $former = null === $form->product->getId() ? [] : self::keys($form->product);
        $form->product->keep($form->photos->kept);
        $this->sections->save($form, $this->write($form, $form->category, $price, $rows));
        $this->prices->recount($form->product);
        $this->events->dispatch(new OffersChanged(array_values(array_unique([...self::keys($form->product), ...$former]))));

        return [];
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
        $product->translate($form->translations);
        $product->brandAs('' === $form->brand ? null : $form->brand);
        $variants = $product->vary($price, $rows);
        $product->pack([] === $variants ? Gtin::parse($form->barcode) : null, Parcel::parse($form->parcel));
        foreach ($variants as $index => $variant) {
            $row = $form->variants[$index];
            $variant->translate($row['translations'] ?? []);
            $variant->pack(Gtin::parse($row['barcode'] ?? ''), Parcel::parse($row['parcel'] ?? []));
        }
        foreach ($form->photos->added as $photo) {
            $product->show($this->photos->store($photo, Photo::PLACE, Photo::SIDE));
        }
        $this->em->flush();

        return $variants;
    }

    private static function unnamed(string $name): ?Refusal
    {
        return '' === $name || mb_strlen($name) > Product::NAME ? new Refusal(t('shop.refusal.name', ['limit' => Product::NAME])) : null;
    }

    /**
     * @param array<string, string> $parcel
     *
     * @return array<string, Refusal>
     */
    private static function unpacked(string $barcode, array $parcel, string $place = ''): array
    {
        return array_filter([
            $place.ProductForm::BARCODE => '' !== $barcode && null === Gtin::parse($barcode) ? new Refusal(t('shop.refusal.barcode')) : null,
            $place.ProductForm::PARCEL => [] !== $parcel && null === Parcel::parse($parcel) ? new Refusal(t('shop.refusal.parcel', ['limit' => Parcel::LIMIT])) : null,
        ]);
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
