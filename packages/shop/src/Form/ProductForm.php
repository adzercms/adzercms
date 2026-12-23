<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/** @phpstan-type Row array{id: string, name: string, price: string} */
final readonly class ProductForm
{
    public const string PHOTOS = 'photos';
    public const string ADDED = 'added';
    private const int BLANK = 3;

    /**
     * @param array<int, Row>    $variants
     * @param list<string>       $photos
     * @param list<UploadedFile> $added
     */
    public function __construct(
        public Product $product,
        public ?Category $category,
        public string $name,
        public string $description,
        public string $price,
        public array $variants,
        public bool $active,
        public array $photos = [],
        public array $added = [],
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
            array_map(static fn (Variant $variant): array => ['id' => (string) $variant->getId(), 'name' => $variant->getName(), 'price' => $variant->getPrice()], $product->getVariants()),
            $product->isActive(),
            self::files($product),
        );
    }

    public static function sent(Product $product, ?Category $category, Request $request): self
    {
        $input = $request->request;
        $variants = [];
        foreach ($input->all('variants') as $index => $sent) {
            $row = ['id' => '', 'name' => '', 'price' => ''];
            foreach (\is_array($sent) ? array_intersect_key($sent, $row) : [] as $name => $value) {
                $row[$name] = \is_string($value) ? trim($value) : '';
            }
            if ('' !== $row['name'].$row['price']) {
                $variants[(int) $index] = $row;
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
            array_values(array_intersect(array_filter($input->all(self::PHOTOS), is_string(...)), self::files($product))),
            array_values(array_filter($request->files->all(self::ADDED), static fn (mixed $file): bool => $file instanceof UploadedFile)),
            $request,
        );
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

    /** @return array<array-key, mixed>|null */
    public function input(string $key): ?array
    {
        $input = $this->request?->request->all()[$key] ?? [];

        return null === $this->request ? null : (\is_array($input) ? $input : []);
    }

    /** @return array<array-key, mixed> */
    public function uploads(string $key): array
    {
        $files = $this->request?->files->all()[$key] ?? [];

        return \is_array($files) ? $files : [];
    }
}
