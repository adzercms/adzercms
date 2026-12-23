<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Style\Font;
use AdzerCMS\Pages\Style\Group;
use AdzerCMS\Pages\Style\Kind;
use AdzerCMS\Pages\Style\Property;
use AdzerCMS\Pages\Style\Screen;
use AdzerCMS\Pages\Style\State;

use function Symfony\Component\Translation\t;

final class BlockStyle
{
    public const BLOCK = '';
    public const ELEMENT = '/^[a-z][a-z0-9-]{0,31}$/';
    public const BASE = '@property --overlay{syntax:"<color>";inherits:false;initial-value:transparent}'
        .'@property --gradient-angle{syntax:"<angle>";inherits:false;initial-value:180deg}'
        .'@property --gradient-stops{syntax:"*";inherits:false;initial-value:transparent,transparent}'
        .'@property --gradient{syntax:"*";inherits:false;initial-value:none}'
        .'@property --picture{syntax:"*";inherits:false;initial-value:none}'
        .'@property --appear{syntax:"*";inherits:false;initial-value:none}';
    public const PAINT = 'var(--gradient),linear-gradient(var(--overlay),var(--overlay)),var(--picture)';
    private const IMAGE = 'background-image';
    private const ANCHOR = 'block-';
    private const POINTED = '(hover:hover)';

    /**
     * @param array<mixed> $rules
     *
     * @return array<string, array<string, array<string, string>>>|Refusal
     */
    public static function rules(array $rules, ?Album $album): array|Refusal
    {
        $style = [];
        foreach ($rules as $target => $screens) {
            $target = (string) $target;
            [$element, $state] = self::parted($target);
            if (!\is_array($screens) || false === $state || (self::BLOCK === $element ? null !== $state : 1 !== preg_match(self::ELEMENT, $element))) {
                return new Refusal(t('pages.refusal.style'));
            }
            foreach ($screens as $screen => $properties) {
                $width = Screen::tryFrom((string) $screen);
                if (null === $width || !\is_array($properties)) {
                    return new Refusal(t('pages.refusal.style'));
                }
                foreach ($properties as $name => $value) {
                    $property = Property::tryFrom((string) $name);
                    if (null === $property || !\is_string($value) || !$property->accepts($value) || !(null === $state ? $property->still() : $property->hovers()) || (self::BLOCK === $element && Group::Place === $property->group())) {
                        return new Refusal(t('pages.refusal.style'));
                    }
                    if (Kind::Picture === $property->kind() && null !== $album && null === $album->path($value)) {
                        return new Refusal(t('pages.refusal.picture', ['field' => $property->label()]));
                    }
                    $style[$target][$width->value][$property->value] = $value;
                }
            }
        }

        return $style;
    }

    public static function anchor(BlockRecord $block): string
    {
        return self::ANCHOR.$block->getId();
    }

    /**
     * @param array<string, array<string, array<string, string>>> $style
     *
     * @return list<string>
     */
    public static function pictures(array $style): array
    {
        return self::values($style, Property::Picture);
    }

    /**
     * @param iterable<BlockRecord> $blocks
     *
     * @return list<string>
     */
    public static function fonts(iterable $blocks): array
    {
        $chosen = [];
        foreach ($blocks as $block) {
            $chosen = [...$chosen, ...self::values($block->getStyle(), Property::FontFamily)];
        }

        return array_values(array_intersect(Font::names(), $chosen));
    }

    /** @param list<BlockRecord> $blocks */
    public static function appears(array $blocks): bool
    {
        return array_any($blocks, static fn (BlockRecord $block): bool => [] !== array_diff(self::values($block->getStyle(), Property::Appearance), [Property::STATIC]));
    }

    /**
     * @param array<string, array<string, array<string, string>>> $style
     *
     * @return list<string>
     */
    private static function values(array $style, Property $property): array
    {
        return array_merge([], ...array_map(static fn (array $screens): array => array_column($screens, $property->value), array_values($style)));
    }

    /**
     * @param array<string, array<string, array<string, string>>> $style
     * @param array<string, string>                               $names
     *
     * @return array<string, array<string, array<string, string>>>
     */
    public static function renamed(array $style, array $names): array
    {
        return array_map(static fn (array $screens): array => array_map(static fn (array $properties): array => array_map(static fn (string $value): string => $names[$value] ?? $value, $properties), $screens), $style);
    }

    /** @param iterable<BlockRecord> $blocks */
    public static function css(iterable $blocks, Album $album, bool $shown = false): string
    {
        $still = [];
        $hovered = [];
        $hidden = [];
        foreach ($blocks as $block) {
            foreach ($block->getStyle() as $target => $screens) {
                [$element, $state] = self::parted($target);
                $selector = '#'.self::anchor($block).(self::BLOCK === $element ? '' : ' [data-element='.$element.']').($state instanceof State ? $state->part() : '');
                foreach ($screens as $screen => $properties) {
                    $lasting = $state instanceof State ? array_intersect_key($properties, [Property::Transition->value => true]) : $properties;
                    $still[$screen] = ($still[$screen] ?? '').self::rule($selector, $lasting, $album);
                    $hovered[$screen] = ($hovered[$screen] ?? '').self::rule($selector.':hover', array_diff_key($properties, $lasting), $album);
                }
                foreach ($shown && self::BLOCK === $element ? [] : self::absences($screens) as $range) {
                    $hidden[$range] = ($hidden[$range] ?? '').$selector.'{display:none}';
                }
            }
        }

        $css = '';
        foreach (Screen::cases() as $screen) {
            $limit = self::limit($screen);
            $css .= self::sheet(self::all($limit), $still[$screen->value] ?? '').self::sheet(self::all([...$limit, self::POINTED]), $hovered[$screen->value] ?? '');
        }
        foreach ($hidden as $range => $rules) {
            $css .= self::sheet($range, $rules);
        }

        return '' === $css ? '' : self::BASE.$css;
    }

    /**
     * @param array<string, array<string, string>> $screens
     *
     * @return list<string>
     */
    private static function absences(array $screens): array
    {
        $ranges = [];
        $from = null;
        foreach (Screen::cases() as $screen) {
            $word = $screens[$screen->value][Property::Visibility->value] ?? null;
            if (Property::HIDDEN === $word) {
                $from ??= $screen;
            } elseif (Property::SHOWN === $word && null !== $from) {
                $ranges[] = self::all([...self::limit($from), '(width>'.$screen->width().'px)']);
                $from = null;
            }
        }

        return null === $from ? $ranges : [...$ranges, self::all(self::limit($from))];
    }

    /** @return list<string> */
    private static function limit(Screen $screen): array
    {
        $width = $screen->width();

        return null === $width ? [] : ['(max-width:'.$width.'px)'];
    }

    /** @param list<string> $conditions */
    private static function all(array $conditions): string
    {
        return implode(' and ', $conditions);
    }

    /** @return array{string, State|false|null} */
    private static function parted(string $target): array
    {
        $at = strpos($target, State::MARK);

        return false === $at ? [$target, null] : [substr($target, 0, $at), State::tryFrom(substr($target, $at + 1)) ?? false];
    }

    private static function sheet(string $condition, string $rules): string
    {
        return '' === $rules || '' === $condition ? $rules : '@media '.$condition.'{'.$rules.'}';
    }

    /** @param array<string, string> $properties */
    private static function rule(string $selector, array $properties, Album $album): string
    {
        $declared = array_merge([], ...array_map(static fn (string $property, string $value): array => self::declared(Property::from($property), $value, $album), array_keys($properties), array_values($properties)));

        return [] === $declared ? '' : $selector.'{'.implode(';', array_map(static fn (string $name, string $value): string => $name.':'.$value, array_keys($declared), $declared)).'}';
    }

    /** @return array<string, string> */
    private static function declared(Property $property, string $value, Album $album): array
    {
        if (Property::Transition === $property) {
            return ['transition' => implode(',', array_map(static fn (Property $faded): string => $faded->value.' '.$value, Property::faded()))];
        }
        if (Property::FontFamily === $property) {
            return array_fill_keys([$property->value, ...Property::FACES], $property->css($value));
        }
        $shown = Kind::Picture === $property->kind() ? $album->shown($value) : null;
        if (Property::Visibility === $property || (Kind::Picture === $property->kind() && null === $shown)) {
            return [];
        }

        return [$property->carrier() => null === $shown ? $property->css($value) : 'url("'.$shown['src'].'")', ...($property->paints() ? [self::IMAGE => self::PAINT] : [])];
    }
}
