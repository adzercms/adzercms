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
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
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
        $language = Filter::choice(self::LANGUAGE, $this->language->choices(), $this->language->instance());
        $table = Table::of($request, AdminEntry::References->route(), [
            Column::live('text', t('admin.translations.text'), static fn (array $row): string => $row['text']),
            Column::live('places', t('admin.translations.places'), static fn (array $row): string => implode(', ', array_column($row['places'], 'label'))),
        ], self::ORDER, filters: [$language], sticky: $sticky, live: true);

        $locale = $language->pick($table->value(self::LANGUAGE));
        $stored = $this->texts->stored($locale);
        $site = $this->hosts->target(Hosts::SITE, $this->context);
        $shown = $label = null;
        $rows = [];

        foreach ($this->texts->catalogue($locale)->all() as $domain => $messages) {
            foreach ($messages as $message => $catalog) {
                $place = $this->editor->select($domain, (string) $message, $catalog, $stored[$domain][$message] ?? null);
                if (null === $place) {
                    continue;
                }
                $text = $stored[$domain][$message] ?? $catalog;
                $fragment = self::fragment($text);
                if ([] === $place) {
                    $shown ??= $this->places->shown();
                    $label ??= $this->placeLabels($site);
                    $places = $this->places($shown[$domain][$message] ?? [], $fragment, $site, $label);
                } else {
                    $places = [[
                        'label' => $place['label']->trans($this->translator),
                        'href' => isset($place['route']) ? $this->router->generate($place['route'], $place['parameters'] ?? []).$fragment : null,
                    ]];
                }
                $rows[] = [
                    'domain' => $domain,
                    'message' => (string) $message,
                    'text' => $text,
                    'stored' => isset($stored[$domain][$message]),
                    'href' => null,
                    'places' => $places,
                ];
            }
        }
        if ($this->language->instance() === $locale) {
            $rows = [...$rows, ...$this->settingRows()];
        }

        return ['template' => '@Admin/admin/_translations.html.twig', 'context' => [
            'table' => $table,
            'rows' => $table->rows($rows),
            'locale' => $locale,
            'changed' => TranslationsController::CHANGED,
        ]];
    }

    /** @return list<array{domain: null, message: string, text: string, stored: false, href: string, places: list<array{label: string, href: null}>}> */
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
                            'places' => [['label' => t('admin.translations.setting', ['page' => $page['title'], 'field' => $field->label])->trans($this->translator), 'href' => null]],
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * @param list<array{kind: PlaceKind, place: string, url: ?string, site: bool}> $places
     * @param \Closure(string, bool): ?string                                       $labelOf
     *
     * @return list<array{label: string, href: ?string}>
     */
    private function places(array $places, string $fragment, ?RequestContext $site, \Closure $labelOf): array
    {
        $cells = [];
        foreach ($places as $place) {
            if (null === $place['url']) {
                $label = t(PlaceKind::Letter === $place['kind'] ? 'admin.translations.letter' : 'admin.translations.notice', ['kind' => t($place['place'])])->trans($this->translator);
                $cells[$label] = ['label' => $label, 'href' => null];
            } else {
                $path = explode('?', $place['url'], 2)[0];
                $label = $labelOf($path, $place['site']);
                // ACMS-CORE-1385
                if (null === $label) {
                    continue;
                }
                $cells[(int) $place['site']."\0".$path] = [
                    'label' => $label,
                    'href' => ($place['site'] && null !== $site ? Hosts::url($site, $place['url']) : $this->context->getBaseUrl().$place['url']).$fragment,
                ];
            }
        }
        uasort($cells, static fn (array $left, array $right): int => [null === $left['href'], $left['label']] <=> [null === $right['href'], $right['label']]);

        return array_values($cells);
    }

    /** @return \Closure(string, bool): ?string */
    private function placeLabels(?RequestContext $site): \Closure
    {
        $items = array_column($this->menus->pages(Area::Admin), 'item');
        $pages = $this->pageMap->all();
        $labels = [];

        return function (string $path, bool $onSite) use ($site, $items, $pages, &$labels): ?string {
            $key = (int) $onSite."\0".$path;
            if (\array_key_exists($key, $labels)) {
                return $labels[$key];
            }

            $context = $onSite && null !== $site ? $site : $this->context;
            try {
                $parameters = Hosts::match($this->router, $context, $path);
            } catch (ResourceNotFoundException|MethodNotAllowedException) {
                return $labels[$key] = null;
            }

            $route = (string) $parameters['_route'];
            $section = $onSite ? null : Menus::current($items, $route);
            $label = ($section ?? PageMap::find($pages, $route, $parameters))?->label;

            return $labels[$key] = $label?->trans($this->translator) ?? rawurldecode($path);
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
