<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Core\Photo\SentPhotos;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Component\HttpFoundation\Request;

/**
 * @phpstan-import-type Translations from TranslatedRecord
 *
 * @phpstan-type Row array{id: string, name: string, price: string, translations?: Translations}
 */
final readonly class ProductForm
{
    use SectionInput;

    public const string PHOTOS = 'photos';
    private const int BLANK = 3;

    /**
     * @param array<int, Row> $variants
     * @param Translations    $translations
     */
    public function __construct(
        public Product $product,
        public ?Category $category,
        public string $name,
        public string $description,
        public string $price,
        public array $variants,
        public bool $active,
        public SentPhotos $photos = new SentPhotos(),
        public array $translations = [],
        private ?Request $request = null,
    ) {
    }

    public static function stored(Product $product): self
    {
        return new self(
            $product,
            $product->getCategory(),
            $product->getName(),
            (string) $product->getDescription(),
            (string) $product->getPrice(),
            array_map(static fn (Variant $variant): array => ['id' => (string) $variant->getId(), 'name' => $variant->getName(), 'price' => $variant->getPrice(), 'translations' => $variant->getTranslations()], $product->getVariants()),
            $product->isActive(),
            new SentPhotos(self::files($product)),
            $product->getTranslations(),
        );
    }

    public static function sent(Product $product, ?Category $category, Request $request, RecordLanguages $languages): self
    {
        $input = $request->request;
        $variants = [];
        foreach ($input->all('variants') as $index => $sent) {
            $row = ['id' => '', 'name' => '', 'price' => ''];
            foreach (\is_array($sent) ? array_intersect_key($sent, $row) : [] as $name => $value) {
                $row[$name] = \is_string($value) ? trim($value) : '';
            }
            if ('' !== $row['name'].$row['price']) {
                $variants[(int) $index] = $row + ['translations' => $languages->sent(Variant::class, $sent[RecordLanguages::FIELD] ?? null)];
            }
        }

        return new self(
            $product,
            $category,
            trim($input->getString('name')),
            trim($input->getString('description')),
            trim($input->getString('price')),
            $variants,
            Toggle::On === Toggle::tryFrom($input->getString('active')),
            SentPhotos::of($request, self::PHOTOS, self::files($product)),
            $languages->sent(Product::class, $input->all()[RecordLanguages::FIELD] ?? null),
            $request,
        );
    }

    /** @return list<mixed> */
    public function values(): array
    {
        $variants = array_map(static fn (array $row): array => [$row['id'], $row['name'], Money::parse($row['price']), $row['translations'] ?? []], $this->variants);

        return [$this->category?->getId(), $this->name, $this->description, Money::parse($this->price), $variants, $this->active, $this->photos->kept, $this->translations];
    }

    /** @return list<string> */
    private static function files(Product $product): array
    {
        return array_map(static fn (Photo $photo): string => $photo->getFile(), $product->getPhotos());
    }

    /** @return array<int, Row> */
    public function rows(): array
    {
        $next = [] === $this->variants ? 0 : max(array_keys($this->variants)) + 1;

        return $this->variants + array_fill($next, self::BLANK, ['id' => '', 'name' => '', 'price' => '']);
    }
}
