<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Admin\Controller\TranslationsController;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Text\PlaceKind;
use AdzerCMS\Core\Text\Texts;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class TranslationsTab implements Tabs
{
    private const KEY = 'translations';
    private const ORDER = 'text';
    private const FRAGMENT = '#:~:text=';
    private const LETTERS = '/[\p{L}\p{N}]/u';
    private const LANGUAGE = 'language';

    private const SETTINGS = [Type::Text, Type::Lines, Type::Markup];

    public function __construct(
        private Texts $texts,
        private Language $language,
        private SettingPages $pages,
        private Settings $settings,
        private TranslatorInterface $translator,
        private TextPlaceRepository $places,
        private Hosts $hosts,
        private RequestContext $context,
        private RouterInterface $router,
        private PageMap $pageMap,
        private Menus $menus,
        private TranslationEditor $editor,
    ) {
    }

    public function page(): string
    {
        return self::ADMIN_REFERENCES;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('admin.translations.tab'), 0)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $site = $this->hosts->target(Hosts::SITE, $this->context);
        $pageAt = $this->pages($site);
        $shown = null;
        // ACMS-UI-0281
        $places = function (array $row) use ($site, $pageAt, &$shown): array {
            if ([] === $row['place']) {
                $shown ??= $this->places->shown();

                return $this->places($shown[$row['domain']][$row['message']] ?? [], $site, $pageAt);
            }

            return [[
                'label' => $row['place']['label']->trans($this->translator),
                'href' => isset($row['place']['route']) ? $this->router->generate($row['place']['route'], $row['place']['parameters'] ?? []) : null,
            ]];
        };

        $language = Filter::choice(self::LANGUAGE, $this->language->choices(), $this->language->instance());
        $table = Table::of($request, AdminEntry::References->route(), [
            Column::live('text', t('admin.translations.text'), static fn (array $row): string => $row['text']),
            Column::live('places', t('admin.translations.places'), static fn (array $row): string => implode(', ', array_column($places($row), 'label'))),
        ], self::ORDER, filters: [$language], sticky: $sticky, live: true);

        $locale = $language->pick($table->value(self::LANGUAGE));
        $stored = $this->texts->stored($locale);
        $rows = [];

        foreach ($this->texts->catalogue($locale)->all() as $domain => $messages) {
            foreach ($messages as $message => $catalog) {
                $place = $this->editor->select($domain, (string) $message, $catalog, $stored[$domain][$message] ?? null);
                if (null !== $place) {
                    $rows[] = [
                        'domain' => $domain,
                        'message' => (string) $message,
                        'text' => $stored[$domain][$message] ?? $catalog,
                        'stored' => isset($stored[$domain][$message]),
                        'href' => null,
                        'place' => $place,
                    ];
                }
            }
        }
        if ($this->language->instance() === $locale) {
            $rows = [...$rows, ...$this->settingRows()];
        }

        /** @var list<array{domain: ?string, message: string, text: string, stored: bool, href: ?string, place: array{label?: TranslatableInterface, route?: string, parameters?: array<string, string|int>}}> $rows */
        $rows = $table->rows($rows);
        $keys = [];
        foreach ($rows as $row) {
            if (null !== $row['domain'] && [] === $row['place']) {
                $keys[$row['domain']][] = $row['message'];
            }
        }
        $shown ??= $this->places->shown($keys);

        return ['template' => '@Admin/admin/_translations.html.twig', 'context' => [
            'table' => $table,
            'rows' => array_map(static function (array $row) use ($places): array {
                $fragment = self::fragment($row['text']);

                return ['places' => array_map(static fn (array $place): array => ['label' => $place['label'], 'href' => null === $place['href'] ? null : $place['href'].$fragment], $places($row))] + $row;
            }, $rows),
            'locale' => $locale,
            'changed' => TranslationsController::CHANGED,
        ]];
    }

    /** @return list<array{domain: null, message: string, text: string, stored: false, href: string, place: array{label: TranslatableInterface}}> */
    private function settingRows(): array
    {
        $rows = [];
        foreach ($this->pages->pages() as $page) {
            foreach ($page['blocks'] as $block) {
                foreach (SettingForm::own($block['fields']) as $field) {
                    $value = $this->settings->get($field->name);
                    if ('' !== $value && \in_array($field->type, self::SETTINGS, true) && $this->editor->accepts($value)) {
                        $rows[] = [
                            'domain' => null,
                            'message' => $field->name,
                            'text' => $value,
                            'stored' => false,
                            'href' => $block['href'].'#setting-'.$field->name,
                            'place' => ['label' => t('admin.translations.setting', ['page' => $page['title'], 'field' => $field->label])],
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * @param list<array{kind: PlaceKind, place: string, page: ?string, url: ?string, site: bool}> $places
     * @param \Closure(string, bool): ?array{route: string, label: string}                         $pageAt
     *
     * @return list<array{label: string, href: ?string}>
     */
    private function places(array $places, ?RequestContext $site, \Closure $pageAt): array
    {
        $cells = [];
        foreach ($places as $place) {
            if (null === $place['url']) {
                $label = t(PlaceKind::Letter === $place['kind'] ? 'admin.translations.letter' : 'admin.translations.notice', ['kind' => t($place['place'])])->trans($this->translator);
                $cells[$label] = ['label' => $label, 'href' => null];
            } else {
                $path = explode('?', $place['url'], 2)[0];
                $page = $pageAt($path, $place['site']);
                // ACMS-CORE-1385
                if (null === $page || $page['route'] !== $place['page']) {
                    continue;
                }
                $cells[(int) $place['site']."\0".$path] = [
                    'label' => $page['label'],
                    'href' => $place['site'] && null !== $site ? Hosts::url($site, $place['url']) : $this->context->getBaseUrl().$place['url'],
                ];
            }
        }
        uasort($cells, static fn (array $left, array $right): int => [null === $left['href'], $left['label']] <=> [null === $right['href'], $right['label']]);

        return array_values($cells);
    }

    /** @return \Closure(string, bool): ?array{route: string, label: string} */
    private function pages(?RequestContext $site): \Closure
    {
        $items = $routes = $pages = null;
        $found = [];

        return function (string $path, bool $onSite) use ($site, &$items, &$routes, &$pages, &$found): ?array {
            $key = (int) $onSite."\0".$path;
            if (\array_key_exists($key, $found)) {
                return $found[$key];
            }

            $parameters = Hosts::find($this->router, $onSite && null !== $site ? $site : $this->context, $path);
            if (null === $parameters) {
                return $found[$key] = null;
            }

            $route = (string) $parameters['_route'];
            $section = $onSite ? null : Menus::current($items ??= array_column($this->menus->pages(Area::Admin), 'item'), $route);
            if (null === $section && \in_array($route, $routes ??= $this->pageMap->routes(), true)) {
                $section = PageMap::find($pages ??= $this->pageMap->all(), $route, $parameters);
            }

            return $found[$key] = ['route' => $route, 'label' => $section?->label->trans($this->translator) ?? rawurldecode($path)];
        };
    }

    private static function fragment(string $text): string
    {
        $literals = [''];
        $depth = 0;
        $quoted = false;
        $plain = strip_tags($text);
        for ($at = 0, $count = \strlen($plain); $at < $count; ++$at) {
            $char = $plain[$at];
            $next = $plain[$at + 1] ?? '';
            if ("'" === $char && "'" === $next) {
                ++$at;
            } elseif ("'" === $char && ($quoted || \in_array($next, ['{', '}', '#', '|'], true))) {
                $quoted = !$quoted;
                continue;
            } elseif (!$quoted && '{' === $char) {
                $literals[] = '';
                ++$depth;
                continue;
            } elseif (!$quoted && '}' === $char) {
                $depth = max(0, $depth - 1);
                continue;
            } elseif ("\n" === $char) {
                $literals[] = '';
                continue;
            }
            if (0 === $depth) {
                $literals[array_key_last($literals)] .= $char;
            }
        }

        $literals = array_values(array_filter(
            array_map(static fn (string $literal): string => trim((string) preg_replace('/\s+/u', ' ', $literal)), $literals),
            static fn (string $literal): bool => 1 === preg_match(self::LETTERS, $literal),
        ));
        if ([] === $literals) {
            return '';
        }

        $ends = 1 === \count($literals) ? $literals : [$literals[0], $literals[\count($literals) - 1]];

        return self::FRAGMENT.implode(',', array_map(static fn (string $literal): string => strtr(rawurlencode($literal), ['-' => '%2D']), $ends));
    }
}
