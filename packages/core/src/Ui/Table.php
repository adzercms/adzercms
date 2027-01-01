<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Doctrine\ORM\Query;
use Doctrine\ORM\Query\AST\JoinAssociationDeclaration;
use Doctrine\ORM\Query\AST\SelectStatement;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\CountWalker;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class Table
{
    public const SIZE = 50;
    public const ROWS = 'rows';
    public const RECORD = 'record';

    /** @var array<string, string> */
    private array $values = [];

    private bool $searched = false;

    public private(set) int $total = 0;

    /**
     * @param list<Column>               $columns
     * @param list<Filter>               $filters
     * @param array<string, mixed>       $sticky
     * @param positive-int               $page
     * @param positive-int               $size
     * @param list<array<string, mixed>> $creation
     */
    private function __construct(
        public readonly array $columns,
        public readonly array $filters,
        public readonly string $route,
        public readonly array $sticky,
        public readonly string $key,
        public readonly bool $ascending,
        public readonly int $page,
        public readonly int $size,
        public readonly bool $live,
        public readonly string $id,
        public readonly ?Order $order,
        public readonly array $creation,
        public readonly ?TranslatableInterface $refusal,
        public readonly ?\DateTimeImmutable $taken,
    ) {
    }

    // ACMS-UI-0265
    // ACMS-UI-0263
    /**
     * @param list<Column>               $columns
     * @param list<Filter>               $filters
     * @param array<string, mixed>       $sticky
     * @param positive-int               $size
     * @param list<array<string, mixed>> $creation
     */
    public static function of(
        Request $request,
        string $route,
        array $columns,
        string $key,
        bool $ascending = true,
        array $filters = [],
        array $sticky = [],
        int $size = self::SIZE,
        bool $live = false,
        string $id = self::ROWS,
        ?Order $order = null,
        array $creation = [],
        ?TranslatableInterface $refusal = null,
        ?\DateTimeImmutable $taken = null,
    ): self {
        return self::declared($request, $route, $columns, $key, $ascending, [self::searching(), ...$filters], $sticky, $size, $live, $id, $order, $creation, $refusal, $taken);
    }

    public static function asked(Request $request, string $id = self::ROWS): string
    {
        return self::values($request, [self::searching()], $id)[Filter::TERM] ?? '';
    }

    private static function searching(): Filter
    {
        return Filter::text(Filter::TERM, t('core.filter.search'));
    }

    // ACMS-UI-0266
    /**
     * @param list<Filter>         $filters
     * @param array<string, mixed> $sticky
     * @param positive-int         $size
     */
    public static function catalog(Request $request, string $route, array $filters = [], array $sticky = [], int $size = self::SIZE): self
    {
        return self::declared($request, $route, [], '', true, $filters, $sticky, $size, false, self::ROWS, null, [], null, null);
    }

    /**
     * @param list<Column>               $columns
     * @param list<Filter>               $filters
     * @param array<string, mixed>       $sticky
     * @param positive-int               $size
     * @param list<array<string, mixed>> $creation
     */
    private static function declared(
        Request $request,
        string $route,
        array $columns,
        string $key,
        bool $ascending,
        array $filters,
        array $sticky,
        int $size,
        bool $live,
        string $id,
        ?Order $order,
        array $creation,
        ?TranslatableInterface $refusal,
        ?\DateTimeImmutable $taken,
    ): self {
        $sortable = [];
        foreach ($columns as $column) {
            if (self::sorts($column, $live)) {
                $sortable[$column->key] = true;
            } elseif (null === $order && null !== $column->label) {
                throw new \LogicException(\sprintf('labelled column %s of listing %s has no order', $column->key, $route));
            }
        }

        $asked = (string) $request->query->get(self::param($id, 'sort'), '');

        if (isset($sortable[$asked])) {
            $key = $asked;
            $ascending = 'asc' === $request->query->get(self::param($id, 'order'), 'desc');
        } elseif (null !== $order) {
            $key = '';
            $ascending = true;
        }

        $table = new self(
            $columns,
            $filters,
            $route,
            array_filter($sticky, static fn (mixed $value): bool => '' !== $value && null !== $value),
            $key,
            $ascending,
            max(1, $request->query->getInt(self::param($id, 'page'), 1)),
            $size,
            $live,
            $id,
            $order,
            $creation,
            $refusal,
            $taken,
        );
        $table->values = self::values($request, $filters, $id);

        return $table;
    }

    /**
     * @param list<Filter> $filters
     *
     * @return array<string, string>
     */
    public static function values(Request $request, array $filters, string $id = self::ROWS): array
    {
        $values = [];

        foreach ($filters as $filter) {
            $value = trim((string) $request->query->get(self::param($id, $filter->name), ''));
            if ('' !== $value && $filter->accepts($value)) {
                $values[$filter->name] = $value;
            }
        }

        return $values;
    }

    public static function record(Request $request): ?int
    {
        $id = $request->query->getInt(self::RECORD);

        return $id > 0 ? $id : null;
    }

    public function term(): string
    {
        $this->searched = true;

        return $this->value(Filter::TERM);
    }

    public function search(QueryBuilder $builder, string $field, string ...$fields): self
    {
        $term = $this->term();
        if ('' !== $term) {
            $builder->andWhere(Filter::matching($builder, $term, [$field, ...array_values($fields)]));
        }

        return $this;
    }

    public function value(string $name): string
    {
        return $this->values[$name] ?? '';
    }

    public function field(Filter $filter): string
    {
        return self::param($this->id, $filter->name);
    }

    /** @return array<string, mixed> */
    public function base(): array
    {
        return $this->sticky + $this->ordering();
    }

    /** @return array<string, string> */
    public function ordering(): array
    {
        return '' === $this->key || !array_any($this->columns, $this->sortable(...)) ? [] : [
            self::param($this->id, 'sort') => $this->key,
            self::param($this->id, 'order') => $this->ascending ? 'asc' : 'desc',
        ];
    }

    /** @return array<string, mixed> */
    public function params(): array
    {
        return $this->query() + $this->base();
    }

    /** @return array<string, string> */
    private function query(): array
    {
        $query = [];

        foreach ($this->values as $name => $value) {
            $query[self::param($this->id, $name)] = $value;
        }

        return $query;
    }

    /** @return array<string, mixed> */
    public function tab(Filter $filter, string $value): array
    {
        $query = $this->query();
        unset($query[$this->field($filter)]);

        return ('' === $value ? [] : [$this->field($filter) => $value]) + $query + $this->base();
    }

    /** @return array<string, mixed> */
    public function pageLink(int $number): array
    {
        return [self::param($this->id, 'page') => $number] + $this->params();
    }

    /** @return array<string, mixed> */
    public function link(string $key): array
    {
        $chosen = $this->key === $key;

        if ($chosen && !$this->ascending && null !== $this->order) {
            return $this->query() + $this->sticky;
        }

        return $this->query() + $this->sticky + [
            self::param($this->id, 'sort') => $key,
            self::param($this->id, 'order') => $chosen && $this->ascending ? 'desc' : 'asc',
        ];
    }

    public function mark(string $key): string
    {
        return $this->key === $key ? 'sorted-'.($this->ascending ? 'asc' : 'desc') : '';
    }

    public function aside(string $key): string
    {
        return true === $this->column($key)?->secondary ? 'hide-sm' : '';
    }

    public function sortable(Column $column): bool
    {
        return self::sorts($column, $this->live);
    }

    public function manual(): bool
    {
        return null !== $this->order && '' === $this->key;
    }

    /** @return int<0, max> */
    public function offset(): int
    {
        return ($this->page - 1) * $this->size;
    }

    public function total(int $total): self
    {
        if (!$this->searched && '' !== $this->value(Filter::TERM)) {
            throw new \LogicException(\sprintf('selection of listing %s leaves its search out', $this->route));
        }
        $this->total = $total;

        return $this;
    }

    /** @return list<Filter> */
    public function shownFilters(): array
    {
        $fields = array_values(array_filter($this->filters, static fn (Filter $filter): bool => !$filter->tabs));

        return $this->total > 0 || array_any($fields, fn (Filter $filter): bool => $filter->supplied() || '' !== $this->value($filter->name)) ? $fields : [];
    }

    public function pages(): int
    {
        return max(1, (int) ceil($this->total / $this->size));
    }

    /** @return array{list<string>, array<string, string>} */
    public function narrowing(): array
    {
        $conditions = [];
        $parameters = [];

        foreach ($this->filters as $filter) {
            $value = $this->value($filter->name);
            if (null !== $filter->field && '' !== $value && null !== $filter->filled) {
                $conditions[] = \sprintf('%s IS %sNULL', $filter->field, $filter->filled === $value ? 'NOT ' : '');
            } elseif (null !== $filter->field && '' !== $value) {
                $parameter = 'filter_'.preg_replace('/\W/', '_', $filter->name);
                $conditions[] = \sprintf('%s = :%s', $filter->field, $parameter);
                $parameters[$parameter] = $value;
            }
        }

        return [$conditions, $parameters];
    }

    public function apply(QueryBuilder $builder): self
    {
        [$conditions, $parameters] = $this->narrowing();

        foreach ($conditions as $condition) {
            $builder->andWhere($condition);
        }
        foreach ($parameters as $parameter => $value) {
            $builder->setParameter($parameter, $value);
        }

        $direction = $this->ascending ? \SortDirection::Ascending : \SortDirection::Descending;

        foreach ($this->fields() as $field) {
            $builder->addOrderBy($field, $direction);
        }

        return $this;
    }

    /**
     * @template T
     *
     * @param Query<mixed, T> $query
     *
     * @return list<T>
     */
    public function paginate(Query $query): array
    {
        $multiplied = self::multiplied($query);
        if (!$multiplied) {
            $query->setHint(CountWalker::HINT_DISTINCT, false);
        }
        $grouped = self::grouped($query);

        $page = (new OffsetPaginator($multiplied && !$grouped, $multiplied || $grouped ? null : false))->paginate($query, Window::fromPageNumberAndSize($this->page, $this->size));
        $this->total($page->getTotalCount());

        return array_values($page->getItems());
    }

    /**
     * @param Query<mixed, mixed> $query
     *
     * @return array{string, class-string, mixed[]}|null
     */
    private static function root(Query $query): ?array
    {
        $statement = $query->getAST();
        $declarations = $statement instanceof SelectStatement ? $statement->fromClause->identificationVariableDeclarations : [];
        $range = 1 === \count($declarations) ? $declarations[0]->rangeVariableDeclaration : null;
        if (null === $range || !class_exists($range->abstractSchemaName)) {
            return null;
        }

        return [$range->aliasIdentificationVariable, $range->abstractSchemaName, $declarations[0]->joins];
    }

    /** @param Query<mixed, mixed> $query */
    private static function grouped(Query $query): bool
    {
        $statement = $query->getAST();

        return $statement instanceof SelectStatement && null !== $statement->groupByClause;
    }

    /** @param Query<mixed, mixed> $query */
    private static function multiplied(Query $query): bool
    {
        $root = self::root($query);
        if (null === $root) {
            return true;
        }

        [$alias, $class, $joins] = $root;
        $manager = $query->getEntityManager();
        $classes = [$alias => $class];

        foreach ($joins as $join) {
            $association = $join->joinAssociationDeclaration;
            if (!$association instanceof JoinAssociationDeclaration) {
                return true;
            }

            $path = $association->joinAssociationPathExpression;
            $metadata = $manager->getClassMetadata($classes[$path->identificationVariable]);
            if (!$metadata->isSingleValuedAssociation($path->associationField)) {
                return true;
            }
            $classes[$association->aliasIdentificationVariable] = $metadata->getAssociationTargetClass($path->associationField);
        }

        return false;
    }

    public function order(string $tail): string
    {
        $direction = $this->ascending ? 'ASC' : 'DESC';
        $parts = [];

        foreach ($this->fields() as $field) {
            $parts[] = $field.' '.$direction;
        }

        $parts[] = $tail;

        return 'ORDER BY '.implode(', ', $parts);
    }

    /**
     * @param list<mixed> $rows
     * @param list<mixed> $lead
     * @param bool        $found the source has searched the rows by itself
     *
     * @return list<mixed>
     */
    public function rows(array $rows, array $lead = [], bool $found = false): array
    {
        $term = $this->term();

        if ('' !== $term && !$found) {
            $matching = fn (mixed $row): bool => $this->matches($row, $term);
            $rows = array_filter($rows, $matching);
            $lead = array_filter($lead, $matching);
        }

        foreach ($this->filters as $filter) {
            $value = $this->value($filter->name);
            if (null !== $filter->value && '' !== $value) {
                $kept = static fn (mixed $row): bool => Filter::key(($filter->value)($row)) === $value;
                $rows = array_filter($rows, $kept);
                $lead = array_filter($lead, $kept);
            }
        }

        $column = $this->column($this->key);

        if (null !== $column?->value) {
            $ranks = self::ranks(array_map($column->value, $rows));
            $kind = \is_string(reset($ranks)) ? \SORT_STRING : \SORT_NUMERIC;
            $this->ascending ? asort($ranks, $kind) : arsort($ranks, $kind);
            $rows = array_map(static fn (int $at): mixed => $rows[$at], array_keys($ranks));
        }

        $rows = [...array_values($lead), ...array_values($rows)];
        $this->total(\count($rows));

        return \array_slice($rows, $this->offset(), $this->size);
    }

    private static function sorts(Column $column, bool $live): bool
    {
        return $live ? null !== $column->value : [] !== $column->fields;
    }

    private static function param(string $id, string $name): string
    {
        return self::ROWS === $id ? $name : $id.'_'.$name;
    }

    /** @return list<string> */
    private function fields(): array
    {
        return ($this->manual() ? $this->order?->fields : $this->column($this->key)?->fields) ?? [];
    }

    private function column(string $key): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key) {
                return $column;
            }
        }

        return null;
    }

    private function matches(mixed $row, string $term): bool
    {
        foreach ($this->columns as $column) {
            if (null !== $column->value && false !== mb_stripos($column->text($row), $term)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, mixed> $values
     *
     * @return array<int, float>|array<int, string>
     */
    private static function ranks(array $values): array
    {
        $texts = array_map(static fn (mixed $value): string => $value instanceof \DateTimeInterface ? $value->format('U.u') : Column::scalar($value), $values);
        if (array_all($texts, static fn (string $text): bool => '' === $text || is_numeric($text))) {
            return array_map(static fn (string $text): float => '' === $text ? -\INF : (float) $text, $texts);
        }

        $collator = new \Collator(\Locale::getDefault());
        $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);

        return array_map(static fn (string $text): string => (string) $collator->getSortKey($text), $texts);
    }
}
