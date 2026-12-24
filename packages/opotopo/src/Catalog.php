<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Opotopo\SellerApi\Catalog\CatalogSource;
use Opotopo\SellerApi\Catalog\ItemRecord;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * @phpstan-type Variant array{name: string, price: string, quantity?: string, stock_tracked?: string, attributes?: array<string, bool|float|int|string>, files?: string, image?: string, includes_3d_model?: bool, update_months?: string}
 * @phpstan-type ListedVariants array{each: string, name: string, price: string, quantity?: string, stock_tracked?: string, attributes?: array<string, string>|string, files?: string, image?: string, includes_3d_model?: string, update_months?: string}
 * @phpstan-type Mapping array{
 *     fields?: array<string, string>,
 *     category?: string,
 *     shop_category?: string,
 *     attributes?: array<string, string>|string,
 *     images?: array{cover?: string, gallery?: string, second?: string},
 *     model3d?: array{url?: string, orientation?: string},
 *     parcel?: array{weight?: string, length?: string, width?: string, height?: string, packaging?: string},
 *     package?: array{manager?: string, name?: string, git?: string},
 *     variants?: list<Variant>|ListedVariants,
 * }
 */
#[AutoconfigureTag]
interface Catalog extends CatalogSource
{
    public function name(): string;

    /** @return Mapping */
    public function mapping(): array;

    /** @return iterable<ItemRecord> */
    public function records(): iterable;
}
