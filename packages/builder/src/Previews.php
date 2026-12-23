<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Values;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Anchor;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Blocks;
use AdzerCMS\Pages\BlockStyle;
use AdzerCMS\Pages\Site;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final readonly class Previews
{
    public const TYPES = 'types';
    public const SAVED = 'saved';

    private const SAMPLE = 'sample';
    private const ROWS = 3;

    public function __construct(
        private Blocks $types,
        private SavedBlockRepository $saved,
        private Site $site,
        private Environment $twig,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return array{types: array<string, array{html: string, style: string}>, saved: array<int, array{html: string, style: string}>} */
    public function of(Document $document): array
    {
        $album = new SampleAlbum($document->album());
        $types = [];
        foreach ($this->types->all() as $key => $type) {
            $html = $this->drawn($type, $this->sample($type), self::SAMPLE, $album);
            if ('' !== trim(strip_tags($html, '<img>'))) {
                $types[$key] = ['html' => $html, 'style' => ''];
            }
        }
        $saved = [];
        foreach ($this->saved->of($document->project()) as $block) {
            $type = $this->types->find($block->getType());
            if (null !== $type) {
                $saved[(int) $block->getId()] = [
                    'html' => $this->drawn($type, $block->getValues(), Anchor::of($block), $document->album()),
                    'style' => BlockStyle::css([$block], $document->album(), shown: true),
                ];
            }
        }

        return [self::TYPES => $types, self::SAVED => $saved];
    }

    /** @param array<string, string> $values */
    private function drawn(Block $type, array $values, string $id, Album $album): string
    {
        $view = $this->site->block($type, $values, $id, false, $album);

        return $this->twig->render($view['template'], $view);
    }

    /** @return array<string, string> */
    private function sample(Block $type): array
    {
        $values = [];
        foreach ($type->fields() as $field) {
            $values[$field->name] = Type::Rows === $field->type ? $this->rows($field) : $this->value($field, 0);
        }

        return $values;
    }

    private function rows(Field $group): string
    {
        $choices = array_filter($group->fields, static fn (Field $cell): bool => Type::Choice === $cell->type);
        $count = [] === $choices ? self::ROWS : min(array_map(static fn (Field $cell): int => \count($cell->choices()), $choices));
        $rows = [];
        for ($at = 0; $at < $count; ++$at) {
            foreach ($group->fields as $cell) {
                $rows[$at][$cell->name] = $this->value($cell, $at);
            }
        }

        return Values::posted($group, $rows) ?? '';
    }

    private function value(Field $field, int $at): string
    {
        return match ($field->type) {
            Type::Text => $field->label->trans($this->translator),
            Type::Lines, Type::Markup => $this->translator->trans('builder.library.sample'),
            Type::Photo, Type::Image => SampleAlbum::PICTURE,
            Type::Choice => (string) (array_keys($field->choices())[$at] ?? ''),
            default => '',
        };
    }
}
