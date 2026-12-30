<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Titled;
use Doctrine\ORM\Query\Expr\Orx;
use Doctrine\ORM\QueryBuilder;
use Symfony\Contracts\Translation\TranslatableInterface;

final class Filter
{
    public const TERM = 'q';
    public const DAY = '/^\d{4}-\d{2}-\d{2}$/';
    private const PHONE = '/^[\d\s\p{Pd}+().]+$/u';
    private const INTEGER_MAX = 2147483647;

    /**
     * @param array<array-key, string|TranslatableInterface> $options
     * @param array<array-key, int>                          $counts
     */
    private function __construct(
        public readonly string $name,
        public readonly ?TranslatableInterface $label,
        public readonly array $options,
        public readonly bool $search,
        public readonly string $selected,
        public readonly bool $hidden,
        public readonly bool $day = false,
        public readonly bool $tabs = false,
        public readonly ?string $field = null,
        public readonly ?\Closure $value = null,
        public readonly ?string $filled = null,
        public readonly array $counts = [],
        public readonly ?string $alert = null,
    ) {
    }

    public function on(string $field): self
    {
        return $this->sourced($field, null, null);
    }

    public function filled(string $field, \BackedEnum|string $value): self
    {
        return $this->sourced($field, null, self::key($value));
    }

    public function by(\Closure $value): self
    {
        return $this->sourced(null, $value, null);
    }

    private function sourced(?string $field, ?\Closure $value, ?string $filled): self
    {
        return new self($this->name, $this->label, $this->options, $this->search, $this->selected, $this->hidden, $this->day, $this->tabs, $field, $value, $filled, $this->counts, $this->alert);
    }

    public static function key(mixed $value): string
    {
        return match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            \is_bool($value) => $value ? '1' : '0',
            \is_scalar($value) => (string) $value,
            default => '',
        };
    }

    public static function text(string $name, TranslatableInterface $label): self
    {
        return new self($name, $label, [], true, '', false);
    }

    /** @param array<array-key, string|TranslatableInterface> $options */
    public static function select(string $name, TranslatableInterface $any, array $options): self
    {
        return new self($name, $any, $options, false, '', false);
    }

    /**
     * @param array<array-key, string|TranslatableInterface> $options
     * @param array<array-key, int>                          $counts
     */
    public static function choice(string $name, array $options, string $selected, bool $hidden = false, array $counts = []): self
    {
        return new self($name, null, $options, false, $selected, $hidden, counts: $counts);
    }

    /**
     * @param array<array-key, string|TranslatableInterface> $options
     * @param array<array-key, int>                          $counts
     */
    public static function tabs(string $name, TranslatableInterface $any, array $options, array $counts = [], ?string $alert = null): self
    {
        return new self($name, $any, $options, false, '', false, tabs: true, counts: $counts, alert: $alert);
    }

    public static function date(string $name, string $selected, bool $hidden = false): self
    {
        return new self($name, null, [], false, $selected, $hidden, true);
    }

    /** @param list<Titled&\BackedEnum> $cases */
    public static function cases(string $name, TranslatableInterface $any, array $cases): self
    {
        return self::select($name, $any, Labels::of($cases));
    }

    public function required(): bool
    {
        return '' !== $this->selected;
    }

    public function supplied(): bool
    {
        return self::TERM !== $this->name && null === $this->field && null === $this->value;
    }

    public function accepts(string $value): bool
    {
        return $this->day ? 1 === preg_match(self::DAY, $value) : $this->search || isset($this->options[$value]);
    }

    public function pick(string $value): string
    {
        return '' !== $value && $this->accepts($value) ? $value : $this->selected;
    }

    /** @param list<string> $fields */
    public static function matching(QueryBuilder $builder, string $term, array $fields): Orx
    {
        $builder->setParameter('term', self::pattern($term));

        return $builder->expr()->orX(...array_map(self::like(...), $fields));
    }

    /**
     * @param list<string> $fields
     *
     * @return array{string, array{term: string}}
     */
    public static function matchingSql(string $term, array $fields): array
    {
        return ['('.implode(' OR ', array_map(self::like(...), $fields)).')', ['term' => self::pattern($term)]];
    }

    public static function phone(QueryBuilder $builder, string $term, string $field): ?string
    {
        $digits = (string) preg_replace('/\D/', '', $term);
        if ('' === $digits || 1 !== preg_match(self::PHONE, $term)) {
            return null;
        }
        $builder->setParameter('digits', '%'.$digits.'%');

        return \sprintf('%s LIKE :digits', $field);
    }

    public static function pattern(string $term): string
    {
        return '%'.addcslashes(mb_strtolower(trim($term)), '%_\\').'%';
    }

    private static function like(string $field): string
    {
        return \sprintf('LOWER(%s) LIKE :term', $field);
    }

    public static function number(string $term): ?int
    {
        $term = trim($term);

        return ctype_digit($term) && (int) $term <= self::INTEGER_MAX ? (int) $term : null;
    }
}
