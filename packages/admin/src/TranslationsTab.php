<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Admin\Controller\TranslationsController;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Text\PlaceKind;
use AdzerCMS\Core\Text\Texts;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;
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
        private SettingForm $form,
        private Settings $settings,
        private TranslatorInterface $translator,
        private TextPlaceRepository $places,
        private Hosts $hosts,
        private RequestContext $context,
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
        ], self::ORDER, t('admin.translations.empty'), filters: [Filter::search(), $language], sticky: $sticky, live: true);

        $locale = $language->pick($table->value(self::LANGUAGE));
        $stored = $this->texts->stored($locale);
        $shown = $this->places->shown();
        $rows = [];

        foreach ($this->texts->catalogue($locale)->all() as $domain => $messages) {
            foreach ($messages as $message => $catalog) {
                $text = $stored[$domain][$message] ?? $catalog;
                $rows[] = [
                    'domain' => $domain,
                    'message' => (string) $message,
                    'text' => $text,
                    'stored' => isset($stored[$domain][$message]),
                    'href' => null,
                    'places' => $this->places($shown[$domain][$message] ?? [], self::fragment($text)),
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
            foreach ($this->form->sections($page['fields']) as $section) {
                foreach ($section['fields'] as $field) {
                    $value = $this->settings->get($field->name);
                    if ('' !== $value && \in_array($field->type, self::SETTINGS, true)) {
                        $rows[] = [
                            'domain' => null,
                            'message' => $field->name,
                            'text' => $value,
                            'stored' => false,
                            'href' => $page['href'].'#setting-'.$field->name,
                            'places' => [['label' => t('admin.translations.setting', ['page' => $page['label'], 'field' => $field->label])->trans($this->translator), 'href' => null]],
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * @param list<array{kind: PlaceKind, place: string, url: ?string, site: bool}> $places
     *
     * @return list<array{label: string, href: ?string}>
     */
    private function places(array $places, string $fragment): array
    {
        $site = $this->hosts->target(Hosts::SITE, $this->context);
        $cells = [];
        foreach ($places as $place) {
            if (null === $place['url']) {
                $label = t(PlaceKind::Letter === $place['kind'] ? 'admin.translations.letter' : 'admin.translations.notice', ['kind' => t($place['place'])])->trans($this->translator);
                $cells[$label] = ['label' => $label, 'href' => null];
            } else {
                $label = rawurldecode(explode('?', $place['url'], 2)[0]);
                $cells[$label] = ['label' => $label, 'href' => ($place['site'] && null !== $site ? Hosts::url($site, $place['url']) : $this->context->getBaseUrl().$place['url']).$fragment];
            }
        }
        uasort($cells, static fn (array $left, array $right): int => [null === $left['href'], $left['label']] <=> [null === $right['href'], $right['label']]);

        return array_values($cells);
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
