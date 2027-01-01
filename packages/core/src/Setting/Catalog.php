<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Setting;

use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Section;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Fragments;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Catalog
{
    /** @param iterable<Owner> $owners */
    public function __construct(
        #[AutowireIterator(Owner::class)]
        private iterable $owners,
        private Bundles $bundles,
        private Fragments $fragments,
        private Hosts $hosts,
    ) {
    }

    /** @return array<string, Field> */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->owned() as [$field]) {
            if (isset($fields[$field->name])) {
                throw new \LogicException(\sprintf('setting key %s is declared by two owners', $field->name));
            }
            $fields[$field->name] = $field;
        }

        $zoned = array_merge(...array_map(static fn (string $zone): array => self::at($fields, $zone), $this->hosts->zones()));

        return array_column([...self::main($fields), ...$zoned], null, 'name');
    }

    /**
     * @param array<array-key, Field> $fields
     *
     * @return list<Field>
     */
    public static function main(array $fields): array
    {
        return array_values(array_filter($fields, static fn (Field $field): bool => !$field->zoneOnly));
    }

    // ACMS-CORE-1383
    /**
     * @param list<Field> $fields
     *
     * @return array<string, array{section: ?Section, fields: list<Field>}> by the keys of the blocks, the fields outside of them first by an empty one
     */
    public static function blocks(array $fields): array
    {
        $blocks = [];
        foreach ($fields as $field) {
            $key = $field->section->key ?? '';
            $blocks[$key] = ['section' => $field->section, 'fields' => [...$blocks[$key]['fields'] ?? [], $field]];
        }

        return array_intersect_key($blocks, ['' => true]) + $blocks;
    }

    /**
     * @param array<array-key, Field> $fields
     *
     * @return list<Field>
     */
    public static function at(array $fields, string $zone): array
    {
        return array_values(array_map(static fn (Field $field): Field => $field->at($zone), array_filter($fields, static fn (Field $field): bool => $field->zoned)));
    }

    // ACMS-CORE-1049
    /** @return array<string, list<Field>> */
    public function system(): array
    {
        $pages = array_fill_keys(array_column(Page::cases(), 'value'), []);
        foreach ($this->owned() as [$field, $bundle]) {
            if (null === $bundle || null !== $field->page) {
                $pages[$field->page->value ?? throw new \LogicException(\sprintf('core setting key %s names no page', $field->name))][] = $field;
            }
        }

        return array_filter($pages, fn (array $fields, string $page): bool => [] !== $fields || $this->fragments->declares(Fragment::ADMIN_SETTINGS.$page), \ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, list<Field>> */
    public function modules(): array
    {
        $modules = [];
        foreach ($this->owned() as [$field, $bundle]) {
            if (null !== $bundle && null === $field->page) {
                $modules[Registry::lowerKey($bundle)][] = $field;
            }
        }
        foreach (array_keys($this->bundles->namespaces()) as $bundle) {
            $key = Registry::lowerKey($bundle);
            if (!isset($modules[$key]) && $this->fragments->declares(Fragment::ADMIN_SETTINGS_MODULE.$key)) {
                $modules[$key] = [];
            }
        }

        return $modules;
    }

    /** @return list<Field> */
    public function credential(string $group): array
    {
        return array_values(array_filter($this->fields(), static fn (Field $field): bool => $group === $field->group));
    }

    /** @return iterable<array{Field, class-string<Module>|null}> */
    private function owned(): iterable
    {
        $prefixes = [];
        foreach (array_keys($this->bundles->namespaces()) as $bundle) {
            $prefixes[$bundle] = Registry::settings($bundle);
        }

        foreach ($this->owners as $owner) {
            $module = $this->bundles->find($owner);
            foreach ($owner->settingFields() as $field) {
                $bundle = $module ?? (null === $field->page ? self::prefixed($prefixes, $field->name) : null);
                if (null !== $bundle && !str_starts_with($field->name, $prefixes[$bundle])) {
                    throw new \LogicException(\sprintf('setting key %s of module %s lacks its prefix %s', $field->name, Registry::key($bundle), $prefixes[$bundle]));
                }
                if ([] !== array_filter($field->fields, static fn (Field $cell): bool => $cell->type->picture())) {
                    throw new \LogicException(\sprintf('setting key %s: a photo cell of a group of rows belongs to page block types', $field->name));
                }
                yield [$field, $bundle];
            }
        }
    }

    /**
     * @param array<class-string<Module>, string> $prefixes
     *
     * @return class-string<Module>|null
     */
    private static function prefixed(array $prefixes, string $name): ?string
    {
        $found = null;
        foreach ($prefixes as $bundle => $prefix) {
            if (str_starts_with($name, $prefix) && (null === $found || \strlen($prefix) > \strlen($prefixes[$found]))) {
                $found = $bundle;
            }
        }

        return $found;
    }
}
