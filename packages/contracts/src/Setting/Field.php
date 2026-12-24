<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Setting;

use AdzerCMS\Contracts\Ui\Scheme;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Field
{
    public bool $zoned;

    /**
     * @param array<array-key, TranslatableInterface>|\Closure(): array<array-key, TranslatableInterface> $choices
     * @param list<Scheme>                                                                                $schemes
     * @param list<Field>                                                                                 $fields
     * @param (\Closure(string): string)|null                                                             $inherited
     */
    public function __construct(
        public string $name,
        public TranslatableInterface $label,
        public Type $type = Type::Text,
        public bool $required = false,
        private array|\Closure $choices = [],
        public ?string $group = null,
        public ?TranslatableInterface $section = null,
        public ?Page $page = null,
        public array $schemes = [],
        public array $fields = [],
        bool $zoned = false,
        public ?self $main = null,
        public bool $zoneOnly = false,
        private ?\Closure $inherited = null,
    ) {
        $this->zoned = $zoned || $zoneOnly;
        if ((Type::Rows === $type) === ([] === $fields) || [] !== array_filter($fields, static fn (Field $field): bool => !$field->type->cell())) {
            throw new \LogicException(\sprintf('setting key %s: only a group of rows declares fields, each of a single value type', $name));
        }
        if ($this->zoned && (null !== $group || Type::Secret === $type || Type::Container === $type)) {
            throw new \LogicException(\sprintf('setting key %s: credentials are the same in every zone of the site', $name));
        }
    }

    public static function key(string $name, string $zone): string
    {
        return $name.'@'.$zone;
    }

    /** @return array<array-key, TranslatableInterface> */
    public function choices(): array
    {
        return $this->choices instanceof \Closure ? ($this->choices)() : $this->choices;
    }

    // ACMS-CORE-1345
    public function inherited(string $value): string
    {
        return null === $this->inherited ? $value : ($this->inherited)($value);
    }

    public function prefixed(string $prefix): self
    {
        return new self(
            $prefix.$this->name,
            $this->label,
            $this->type,
            $this->required,
            $this->choices,
            null === $this->group ? null : $prefix.$this->group,
            $this->section,
            $this->page,
            $this->schemes,
            $this->fields,
            $this->zoned,
            zoneOnly: $this->zoneOnly,
            inherited: $this->inherited,
        );
    }

    public function at(string $zone): self
    {
        return new self(
            self::key($this->name, $zone),
            $this->label,
            $this->type,
            choices: $this->choices,
            section: $this->section,
            page: $this->page,
            schemes: $this->schemes,
            fields: $this->fields,
            main: $this,
            inherited: $this->inherited,
        );
    }

    public function basename(): string
    {
        $position = strrpos($this->name, '.');

        return false === $position ? $this->name : substr($this->name, $position + 1);
    }
}
