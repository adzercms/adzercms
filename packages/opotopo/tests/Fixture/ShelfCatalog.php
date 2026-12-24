<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests\Fixture;

use AdzerCMS\Opotopo\Catalog;
use AdzerCMS\Opotopo\Records;
use Opotopo\SellerApi\Catalog\ItemRecord;
use Opotopo\SellerApi\Catalog\KeyedCatalogSource;

final class ShelfCatalog implements Catalog, KeyedCatalogSource
{
    public const NAME = 'shelf';

    /** @var array<string, array<string, mixed>> */
    public array $rows = [];

    public function __construct(private readonly Records $records)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function mapping(): array
    {
        return [
            'fields' => ['sku' => 'sku', 'title' => 'title', 'price' => 'price'],
            'category' => 'category',
            'images' => ['cover' => 'cover'],
            'package' => ['manager' => 'manager', 'name' => 'package', 'git' => 'git'],
        ];
    }

    public function records(): iterable
    {
        return $this->recordsOf(array_keys($this->rows));
    }

    /**
     * @param array<string> $keys
     *
     * @return iterable<ItemRecord>
     */
    public function recordsOf(array $keys): iterable
    {
        foreach (array_intersect_key($this->rows, array_flip($keys)) as $key => $row) {
            yield $this->records->record((string) $key, $row);
        }
    }
}
