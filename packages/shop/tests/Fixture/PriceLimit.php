<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Shop\Catalog\CatalogCondition;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Catalog\CatalogOrder;
use AdzerCMS\Shop\Catalog\CatalogPanel;
use AdzerCMS\Shop\Catalog\DefaultOrder;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Sale\ShownPrices;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Translation\StaticMessage;

final class PriceLimit implements CatalogFilter, DefaultOrder
{
    public const FIRST = 'limit';
    public const SECOND = 'other';
    public const CHEAP = 'cheap';
    public const VARIED = 'varied';

    public bool $ready = false;
    public ?string $title = null;
    public ?string $order = null;
    public ?CatalogOrder $default = null;

    /** @var list<int> */
    public array $closed = [];

    public function __construct(private readonly string $key, private readonly ShownPrices $prices)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function accept(string|array $value, array $pages): array
    {
        $value = \is_array($value) ? $value : [];
        $fitting = array_filter([
            'upto' => is_numeric($value['upto'] ?? null) ? $value['upto'] : null,
            'sort' => \in_array($value['sort'] ?? null, [self::CHEAP, self::VARIED], true) ? $value['sort'] : null,
        ]);

        return $this->ready && [] !== $fitting ? array_map(static fn (): array => $fitting, array_diff_key($pages, array_flip($this->closed))) : [];
    }

    public function narrow(QueryBuilder $products, string|array $value): ?CatalogOrder
    {
        if (isset($value['upto'])) {
            $products->andWhere(\sprintf('%s <= :%s_upto', $this->prices->expression($products), $this->key))->setParameter($this->key.'_upto', $value['upto']);
        }

        return match ($value['sort'] ?? null) {
            self::CHEAP => new CatalogOrder(CatalogOrder::PRICE),
            self::VARIED => new CatalogOrder(
                \sprintf('(SELECT COUNT(%1$s_v.id) FROM %2$s %1$s_v WHERE %1$s_v.product = %3$s AND %1$s_v.price > :%1$s_floor)', $this->key, Variant::class, self::PRODUCT),
                \SortDirection::Descending,
                [$this->key.'_floor' => '0'],
            ),
            default => null,
        };
    }

    public function order(array $values): ?CatalogOrder
    {
        return isset($values[$this->key]) ? null : $this->default;
    }

    public function panel(?Category $category, string|array|null $value): ?CatalogPanel
    {
        if (!$this->ready) {
            return null;
        }
        $upto = \is_array($value) ? $value['upto'] ?? null : null;

        return new CatalogPanel(
            '@Theme/_filter_field.html.twig',
            ['filter' => Filter::text($this->key.'[upto]', new StaticMessage('Up to')), 'value' => $upto],
            null === $upto ? [] : [new CatalogCondition(new StaticMessage('Up to '.$upto), array_diff_key((array) $value, ['upto' => true]))],
            null === $this->title ? null : new StaticMessage($this->title),
            $this->order,
        );
    }
}
