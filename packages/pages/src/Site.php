<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Seo\Breadcrumbs;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Values;
use AdzerCMS\Core\Text\FieldText;
use AdzerCMS\Core\Text\TextValues;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @phpstan-type Drawn array{template: string, key: string, id: string, values: array<string, mixed>, data: array<string, mixed>, level: int}
 * @phpstan-type Sheet array{title: string, description: string, card: ?string, header: bool, footer: bool, heading: ?string, tabs: list<array{label: string, href: string, active: bool}>, blocks: list<Drawn>, windows: list<Drawn>, style: string, fonts: list<string>, heads: list<string>, appears: bool, pins: bool, schema: list<array<string, mixed>>}
 */
final readonly class Site
{
    public function __construct(
        private Blocks $blocks,
        private PageBlockRepository $repository,
        private PageRepository $pages,
        private Brand $brand,
        private UrlGeneratorInterface $urls,
        private Pictures $pictures,
        private Breadcrumbs $breadcrumbs,
        private TextValues $values,
    ) {
    }

    /** @return Sheet */
    public function view(Page $page, bool $marked = false): array
    {
        $view = $this->sheet($this->title($page), $this->repository->of($page), $this->pictures, $marked);

        return [
            'description' => $this->values->fill($page->getDescription() ?? ''),
            'card' => $this->card($page),
            'header' => !$page->isHeaderHidden(),
            'footer' => !$page->isFooterHidden(),
            'tabs' => $this->tabs($page),
            'schema' => array_values(array_filter([...$this->page($page), ...$view['schema']])),
        ] + $view;
    }

    /**
     * @param iterable<BlockRecord> $records
     *
     * @return Sheet
     */
    public function sheet(string $title, iterable $records, Album $album, bool $marked = false): array
    {
        $blocks = [];
        $windows = [];
        $shown = [];
        $types = [];
        $schema = [];
        foreach ($records as $record) {
            $type = $this->blocks->find($record->getType());
            if (null === $type) {
                continue;
            }
            $shown[] = $record;
            $types[$type->key()] = $type;
            $drawn = $this->block($type, $record->getValues(), Anchor::of($record), [] === $blocks && !$record->isWindowed(), $album, $marked);
            if ($record->isWindowed()) {
                $windows[] = $drawn;
            } else {
                $blocks[] = $drawn;
            }
            $schema[] = $type->schema($record->getValues());
        }

        return ['title' => $title, 'description' => '', 'card' => null, 'header' => true, 'footer' => true, 'heading' => 1 === ($blocks[0]['level'] ?? null) ? null : $title, 'tabs' => [], 'blocks' => $blocks, 'windows' => $windows, 'style' => BlockStyle::css($shown, $album), 'fonts' => BlockStyle::fonts($shown), 'heads' => Blocks::heads($types), 'appears' => BlockStyle::appears($shown), 'pins' => BlockStyle::pins($shown), 'schema' => array_values(array_filter($schema))];
    }

    /**
     * @param array<string, string> $stored
     *
     * @return Drawn
     */
    public function block(Block $type, array $stored, string $id, bool $first, Album $album, bool $marked = false): array
    {
        $values = [];
        foreach ($type->fields() as $field) {
            $value = $stored[$field->name] ?? '';
            $path = $marked ? $field->name : null;
            $values[$field->name] = Type::Rows === $field->type
                ? self::rows($field, Values::entries($field, $value), $path, $album)
                : self::shown($field, $value, $path, $album);
        }

        $headed = $type instanceof Headed ? $type->headed($stored) : '' !== ($values[Block::TITLE] ?? '');

        return ['template' => $type->template(), 'key' => $type->key(), 'id' => $id, 'values' => $values, 'data' => $type->data($stored, $album), 'level' => $first && $headed ? 1 : 2];
    }

    /** @return list<array{label: string, href: string, active: bool}> */
    private function tabs(Page $page): array
    {
        if (Page::ROOT === $page->getPath()) {
            return [];
        }
        $root = Page::ROOT.explode('/', substr($page->getPath(), 1), 2)[0];
        $section = $this->pages->section($root);
        $paths = array_map(static fn (Page $one): string => $one->getPath(), $section);
        if (\count($section) < 2 || !\in_array($root, $paths, true) || !\in_array($page, $section, true)) {
            return [];
        }

        return array_map(fn (Page $one): array => [
            'label' => $this->label($one),
            'href' => $this->url($one, UrlGeneratorInterface::ABSOLUTE_PATH),
            'active' => $one === $page,
        ], $section);
    }

    private function card(Page $page): ?string
    {
        $card = $page->getCard();

        return null === $card ? null : $this->urls->generate(PageController::CARD, ['name' => basename($card, Photos::EXTENSION)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @return list<array<string, mixed>> */
    private function page(Page $page): array
    {
        if (Page::ROOT !== $page->getPath()) {
            return [Breadcrumbs::schema($this->breadcrumbs->trail([['name' => $this->label($page), 'url' => $this->url($page)]]))];
        }
        $root = $this->urls->generate(PageController::ROOT, [], UrlGeneratorInterface::ABSOLUTE_URL);

        $organization = ['@id' => $root.'#organization'];

        return [
            ['@type' => 'WebSite', '@id' => $root.'#website', 'name' => $this->brand->title(), 'url' => $root, 'publisher' => $organization],
            array_filter(['@type' => 'Organization', ...$organization, 'name' => $this->brand->title(), 'url' => $root, 'logo' => $this->brand->logo()]),
        ];
    }

    /**
     * @param list<array<string, string>> $entries
     *
     * @return list<array<string, FieldText|string|array{src: string, width: int, height: int}|null>>
     */
    private static function rows(Field $field, array $entries, ?string $path, Album $album): array
    {
        $rows = [];
        foreach ($entries as $at => $entry) {
            $row = [];
            foreach ($field->fields as $cell) {
                $row[$cell->name] = self::shown($cell, $entry[$cell->name] ?? '', null === $path ? null : \sprintf('%s.%d.%s', $path, $at, $cell->name), $album);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return FieldText|string|array{src: string, width: int, height: int}|null */
    private static function shown(Field $field, string $value, ?string $path, Album $album): FieldText|string|array|null
    {
        return match (true) {
            $field->type->picture() => '' === $value ? null : $album->shown($value),
            null === $path => $value,
            default => FieldText::of($value, $path, $field->type),
        };
    }

    public function title(Page $page): string
    {
        return $this->values->fill($page->getTitle());
    }

    public function label(Page $page): string
    {
        return $page->getMenuLabel() ?? $this->title($page);
    }

    public function url(Page $page, int $reference = UrlGeneratorInterface::ABSOLUTE_URL): string
    {
        return Page::ROOT === $page->getPath()
            ? $this->urls->generate(PageController::ROOT, [], $reference)
            : $this->urls->generate(PageController::PAGE, ['path' => substr($page->getPath(), 1)], $reference);
    }
}
