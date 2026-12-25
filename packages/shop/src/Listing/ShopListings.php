<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Core\Attachment\AttachmentRecord;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Opotopo\Catalog as OpotopoCatalog;
use AdzerCMS\Opotopo\ItemPage;
use AdzerCMS\Opotopo\ItemPages;
use AdzerCMS\Opotopo\Records;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Controller\Admin\ProductController;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Products;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Catalog\ItemRecord;
use Opotopo\SellerApi\Catalog\KeyedCatalogSource;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;

final readonly class ShopListings implements OpotopoCatalog, KeyedCatalogSource, ItemPages
{
    public const string NAME = 'shop';
    public const int PHOTOS = 10;
    public const string PREFIX = 'shop-';
    private const int TITLE = 200;
    private const string OFFER = 'PRODUCT';
    private const int PORTION = 100;

    /** @param iterable<ListingDetails> $owners */
    public function __construct(
        private Products $products,
        private Categories $categories,
        private Offers $offers,
        private Records $records,
        private EntityManagerInterface $em,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        #[AutowireIterator(ListingDetails::class)]
        private iterable $owners,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function mapping(): array
    {
        return [
            'fields' => [
                'sku' => 'sku',
                'title' => 'title',
                'description' => 'description',
                'offerType' => 'offer',
                'price' => 'price',
                'quantity' => 'quantity',
                'stockTracked' => 'tracked',
                'quantityAt' => 'counted',
                'brand' => 'brand',
                'barcode' => 'barcode',
            ],
            'parcel' => array_combine(Parcel::SIZES, Parcel::SIZES),
            'product_card' => ['code' => 'commodity'],
            'shop_category' => 'category',
            'attributes' => 'attributes',
            'images' => ['cover' => 'photos', 'gallery' => 'photos'],
            'model3d' => ['url' => 'model', 'orientation' => 'turn'],
            'variants' => ['each' => 'variants', 'name' => 'name', 'price' => 'price', 'files' => 'files'],
        ];
    }

    public function records(): iterable
    {
        return $this->of(array_keys($this->products->names()));
    }

    /**
     * @param array<string> $keys
     *
     * @return iterable<ItemRecord>
     */
    public function recordsOf(array $keys): iterable
    {
        return $this->of(self::products($keys));
    }

    public function pages(array $keys): array
    {
        $pages = [];
        foreach ($this->products->ranked(self::products($keys)) as $product) {
            $url = $this->urls->generate(ProductController::PRODUCT, ['id' => $product->getId()]);
            foreach ([new Offer($product, null), ...Offers::positions($product)] as $offer) {
                $pages[$offer->key()] = new ItemPage($offer->name(), $url);
            }
        }

        return $pages;
    }

    /**
     * @param array<string> $keys
     *
     * @return list<int>
     */
    private static function products(array $keys): array
    {
        return array_values(array_unique(array_map(static fn (string $key): int => Offer::ids($key)[0], $keys)));
    }

    /**
     * @param list<int> $products
     *
     * @return iterable<ItemRecord>
     */
    private function of(array $products): iterable
    {
        foreach (array_chunk($products, self::PORTION) as $ids) {
            $this->categories->all();
            // ACMS-SHOP-0349
            $counted = now();
            $products = $this->products->ranked($ids);
            $offers = $this->offers->each($products);
            $details = $this->details($products);
            foreach ($products as $product) {
                $id = (int) $product->getId();
                yield from $this->listed($offers[$id], $details[$id] ?? new Details(), $counted);
            }
            $this->em->clear();
        }
    }

    /**
     * @param list<Product> $products
     *
     * @return array<int, Details>
     */
    private function details(array $products): array
    {
        if ([] === $products) {
            return [];
        }

        $details = [];
        foreach ($this->owners as $owner) {
            foreach ($owner->details($products) as $id => $own) {
                $details[$id] = isset($details[$id]) ? $details[$id]->with($own) : $own;
            }
        }

        return $details;
    }

    /**
     * @param non-empty-list<Offer> $offers
     *
     * @return iterable<ItemRecord>
     */
    private function listed(array $offers, Details $details, \DateTimeImmutable $counted): iterable
    {
        $filed = array_filter($offers, static fn (Offer $offer): bool => [] !== ($details->files[$offer->key()] ?? []));
        if ([] !== $filed) {
            $sold = array_values(array_filter($filed, static fn (Offer $offer): bool => null === $offer->terms->refusal));
            if ([] !== $sold) {
                $prices = array_map(static fn (Offer $offer): string => $offer->price(), $sold);
                yield $this->record(new Offer($sold[0]->product, null), array_reduce($prices, Money::least(...), $prices[0]), null, $counted, $details, $this->variants($sold, $details->files));
            }

            return;
        }

        foreach ($offers as $offer) {
            if (null === $offer->terms->refusal || null !== $offer->terms->left) {
                yield $this->record($offer, $offer->price(), null === $offer->terms->refusal ? $offer->terms->left : 0, $counted, $details);
            }
        }
    }

    /** @param list<ItemRecord> $variants */
    private function record(Offer $offer, string $price, ?int $quantity, \DateTimeImmutable $counted, Details $details, array $variants = []): ItemRecord
    {
        $model = $details->model;
        $product = $offer->product;
        $parcel = [] === $variants ? $offer->parcel() : null;

        return $this->records->record($offer->key(), [
            'sku' => self::PREFIX.$offer->key(),
            'title' => $offer->name(self::TITLE),
            'description' => $product->getDescription(),
            'offer' => self::OFFER,
            'price' => $price,
            // ACMS-SHOP-0282
            ...null === $quantity ? ['tracked' => false] : ['quantity' => $quantity],
            'counted' => $counted,
            'brand' => $product->getBrand(),
            'barcode' => $offer->barcode(),
            'commodity' => $product->commodityCode(),
            ...null === $parcel ? [] : [Parcel::WEIGHT => $parcel->grams()] + $parcel->typed(),
            'category' => array_map(static fn (Category $step): string => $step->getName(), $product->getCategory()->path()),
            'attributes' => $details->attributes,
            ...null === $model ? [] : ['model' => $model->url, 'turn' => ['rollDeg' => $model->roll, 'pitchDeg' => $model->pitch, 'yawDeg' => $model->yaw]],
            'photos' => array_map(static fn (Photo $photo): string => Photos::relative(Photo::PLACE, $photo->getFile()), \array_slice($product->getPhotos(), 0, self::PHOTOS)),
            'variants' => $variants,
        ]);
    }

    /**
     * @param non-empty-list<Offer>                    $offers
     * @param array<array-key, list<AttachmentRecord>> $files
     *
     * @return list<ItemRecord>
     */
    private function variants(array $offers, array $files): array
    {
        return array_map(fn (Offer $offer): ItemRecord => $this->records->record($offer->key(), [
            'name' => $offer->variant?->getName() ?? $this->translator->trans('shop.listing.files'),
            'price' => $offer->price(),
            'files' => array_map($this->records->attachment(...), $files[$offer->key()] ?? []),
        ]), $offers);
    }
}
