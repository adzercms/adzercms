<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Security\ModuleVoter;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Ui\Fragments;
use AdzerCMS\Core\Ui\PageTabs;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * @phpstan-type Block array{key: string, label: TranslatableInterface, params: array<string, string>, href: string, fields: list<Field>}
 * @phpstan-type Entry array{title: TranslatableInterface, route: string, href: string, place: string, page: ?Page, module: ?string, blocks: non-empty-array<string, Block>}
 * @phpstan-type Sheet array{label: TranslatableInterface, href: string, active: bool}
 * @phpstan-type Item array{label: TranslatableInterface, href: string, active: bool, pages: list<Sheet>}
 * @phpstan-type Group array{label: TranslatableInterface, subgroups: list<array{label: ?TranslatableInterface, items: list<Item>}>}
 */
final readonly class SettingPages
{
    public const SYSTEM_ROUTE = 'admin_settings';
    public const MODULE_ROUTE = 'admin_settings_module';

    /** @param iterable<Guided> $guides */
    public function __construct(
        private Catalog $catalog,
        private AssembledModules $assembled,
        private Bundles $bundles,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private AuthorizationCheckerInterface $authorization,
        private PageTabs $sheets,
        private Fragments $fragments,
        #[AutowireIterator(Guided::class)]
        private iterable $guides,
    ) {
    }

    /** @return list<Entry> */
    public function pages(): array
    {
        $system = $this->catalog->system();
        if (!$this->authorization->isGranted(ModuleVoter::MANAGE)) {
            unset($system[ModuleSources::PAGE->value]);
        }

        $pages = [];
        foreach ($system as $key => $fields) {
            $page = Page::from($key);
            $pages[] = ['page' => $page, 'module' => null] + $this->entry($page->label(), self::SYSTEM_ROUTE, ['page' => $key], 'section', Fragment::ADMIN_SETTINGS.$key, $fields);
        }
        $assembled = $this->assembled->modules();
        foreach ($this->catalog->modules() as $key => $fields) {
            $pages[] = ['page' => null, 'module' => $key] + $this->entry($assembled[$key]['title'], self::MODULE_ROUTE, ['key' => $key], 'page', Fragment::ADMIN_SETTINGS_MODULE.$key, $fields);
        }

        return $pages;
    }

    // ACMS-CORE-1383
    /**
     * @param array<string, string> $params
     * @param string                $named  the parameter of the route that names the block
     * @param list<Field>           $fields
     *
     * @return array{title: TranslatableInterface, route: string, href: string, place: string, blocks: non-empty-array<string, Block>}
     */
    private function entry(TranslatableInterface $title, string $route, array $params, string $named, string $place, array $fields): array
    {
        $grouped = Catalog::blocks($fields);
        if ([] === $grouped || $this->fragments->declares($place)) {
            $grouped = ['' => $grouped[''] ?? ['section' => null, 'fields' => []]] + $grouped;
        }
        $blocks = [];
        foreach ($grouped as $key => ['section' => $section, 'fields' => $own]) {
            $address = '' === $key ? $params : $params + [$named => $key];
            $blocks[$key] = ['key' => $key, 'label' => $section->label ?? $title, 'params' => $address, 'href' => $this->urls->generate($route, $address), 'fields' => $own];
        }

        return ['title' => $title, 'route' => $route, 'href' => $this->urls->generate($route, $params), 'place' => $place, 'blocks' => $blocks];
    }

    /** @return list<Group> */
    public function menu(?Page $page, ?string $module, string $sheet = ''): array
    {
        $assembled = $this->assembled->modules();
        $system = [];
        $features = [];
        $kinds = [];
        foreach ($this->pages() as $entry) {
            $open = $entry['page'] === $page && $entry['module'] === $module;
            $item = [
                'label' => $entry['title'],
                'href' => $entry['href'],
                'active' => $open && '' === $sheet,
                'pages' => $open ? array_map(static fn (array $nested): array => $nested + ['active' => $nested['key'] === $sheet], $this->nested($entry)) : [],
            ];
            if (null === $entry['module']) {
                $system[] = $item;

                continue;
            }
            $kind = $assembled[$entry['module']]['kind'];
            if (CoreKind::Feature === $kind) {
                $features[] = $item;
            } else {
                $kinds[$kind->key()]['label'] = $kind->label();
                $kinds[$kind->key()]['items'][] = $item;
            }
        }

        $kinds = array_values($kinds);
        usort($kinds, $this->byLabel(...));

        return array_values(array_filter([
            ['label' => t('admin.settings.system'), 'subgroups' => [['label' => null, 'items' => $system]]],
            ['label' => t('admin.settings.modules'), 'subgroups' => [['label' => null, 'items' => $this->sorted($features)]]],
            ['label' => t('admin.settings.integrations'), 'subgroups' => array_map(fn (array $kind): array => ['label' => $kind['label'], 'items' => $this->sorted($kind['items'])], $kinds)],
        ], static fn (array $group): bool => array_any($group['subgroups'], static fn (array $subgroup): bool => [] !== $subgroup['items'])));
    }

    // ACMS-CORE-1381
    /**
     * @param Entry $entry
     *
     * @return list<array{key: string, label: TranslatableInterface, href: string}>
     */
    private function nested(array $entry): array
    {
        $module = $entry['module'];

        return [
            ...array_values(array_map(static fn (array $block): array => ['key' => $block['key'], 'label' => $block['label'], 'href' => $block['href']], array_diff_key($entry['blocks'], ['' => true]))),
            ...null === $module ? [] : array_values(array_map(fn (array $sheet): array => [
                'key' => $sheet['tab']->key,
                'label' => $sheet['tab']->label,
                'href' => $this->urls->generate(self::MODULE_ROUTE, ['key' => $module, 'page' => $sheet['tab']->key]),
            ], $this->sheets->of(Tabs::ADMIN_SETTINGS_MODULE.$module, null))),
        ];
    }

    // ACMS-CORE-1382
    /** @return list<array{label: string, place: ?string, href: string}> */
    public function found(string $term): array
    {
        $words = preg_split('~\s+~u', mb_strtolower($term), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if ([] === $words) {
            return [];
        }
        $told = fn (TranslatableInterface $text): string => $text->trans($this->translator);
        $names = static fn (string $text, string $word): bool => str_contains(mb_strtolower($text), $word);
        $found = [];
        foreach ($this->pages() as $entry) {
            foreach ([...['' => ['key' => '', 'label' => $entry['title'], 'href' => $entry['href']]], ...$this->nested($entry)] as $page) {
                $place = implode(' — ', array_unique([$told($entry['title']), $told($page['label'])]));
                if (array_all($words, static fn (string $word): bool => $names($place, $word))) {
                    $found[] = ['label' => $place, 'place' => null, 'href' => $page['href']];
                }
                $fields = $entry['blocks'][$page['key']]['fields'] ?? [];
                $open = array_column(SettingForm::own($fields), 'name');
                foreach ($fields as $field) {
                    $own = implode("\n", array_map($told, [$field->label, ...array_values($field->choices()), ...array_column($field->fields, 'label')]));
                    if (array_any($words, static fn (string $word): bool => $names($own, $word)) && array_all($words, static fn (string $word): bool => $names($own."\n".$place, $word))) {
                        $found[] = ['label' => $told($field->label), 'place' => $place, 'href' => $page['href'].'#setting-'.(\in_array($field->name, $open, true) ? $field->name : $field->group)];
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<TranslatableInterface> */
    public function guide(string $module): array
    {
        foreach ($this->guides as $guided) {
            if (Registry::lowerKey($this->bundles->owner($guided)) === $module) {
                return $guided->guide();
            }
        }

        return [];
    }

    /**
     * @param list<Item> $items
     *
     * @return list<Item>
     */
    private function sorted(array $items): array
    {
        usort($items, $this->byLabel(...));

        return $items;
    }

    /**
     * @param array{label: TranslatableInterface} $one
     * @param array{label: TranslatableInterface} $other
     */
    private function byLabel(array $one, array $other): int
    {
        $collator = new \Collator($this->translator->getLocale());

        return (int) $collator->compare($one['label']->trans($this->translator), $other['label']->trans($this->translator));
    }
}
