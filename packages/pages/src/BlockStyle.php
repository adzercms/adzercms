<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Pages\Entity\BlockRecord;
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
    public const BASE = '@property '.self::OVERLAY.'{syntax:"<color>";inherits:false;initial-value:transparent}';
    private const ANCHOR = 'block-';
    private const OVERLAY = '--overlay';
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
        $names = [];
        foreach ($style as $screens) {
            foreach ($screens as $properties) {
                $names = [...$names, ...array_values(array_filter($properties, static fn (string $value, string $property): bool => Kind::Picture === Property::tryFrom($property)?->kind(), \ARRAY_FILTER_USE_BOTH))];
            }
        }

        return $names;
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
    public static function css(iterable $blocks, Album $album): string
    {
        $still = [];
        $hovered = [];
        foreach ($blocks as $block) {
            foreach ($block->getStyle() as $target => $screens) {
                [$element, $state] = self::parted($target);
                $selector = '#'.self::anchor($block).(self::BLOCK === $element ? '' : ' [data-element='.$element.']').($state instanceof State ? $state->part() : '');
                foreach ($screens as $screen => $properties) {
                    $lasting = $state instanceof State ? array_intersect_key($properties, [Property::Transition->value => true]) : $properties;
                    $still[$screen] = ($still[$screen] ?? '').self::rule($selector, $lasting, $album);
                    $hovered[$screen] = ($hovered[$screen] ?? '').self::rule($selector.':hover', array_diff_key($properties, $lasting), $album);
                }
            }
        }

        $css = '';
        foreach (Screen::cases() as $screen) {
            $width = $screen->width();
            $limit = null === $width ? [] : ['(max-width:'.$width.'px)'];
            $css .= self::sheet($limit, $still[$screen->value] ?? '').self::sheet([...$limit, self::POINTED], $hovered[$screen->value] ?? '');
        }

        return '' === $css ? '' : self::BASE.$css;
    }

    /** @return array{string, State|false|null} */
    private static function parted(string $target): array
    {
        $at = strpos($target, State::MARK);

        return false === $at ? [$target, null] : [substr($target, 0, $at), State::tryFrom(substr($target, $at + 1)) ?? false];
    }

    /** @param list<string> $conditions */
    private static function sheet(array $conditions, string $rules): string
    {
        return '' === $rules || [] === $conditions ? $rules : '@media '.implode(' and ', $conditions).'{'.$rules.'}';
    }

    /** @param array<string, string> $properties */
    private static function rule(string $selector, array $properties, Album $album): string
    {
        $declarations = implode(';', array_filter(array_map(static fn (string $property, string $value): ?string => self::declaration($property, $value, $album), array_keys($properties), $properties)));

        return '' === $declarations ? '' : $selector.'{'.$declarations.'}';
    }

    private static function declaration(string $property, string $value, Album $album): ?string
    {
        if (Property::Transition->value === $property) {
            return 'transition:'.implode(',', array_map(static fn (Property $faded): string => $faded->value.' '.$value, Property::faded()));
        }
        if (Kind::Picture !== Property::tryFrom($property)?->kind()) {
            return $property.':'.$value;
        }
        $shown = $album->shown($value);

        return null === $shown ? null : $property.':linear-gradient(var('.self::OVERLAY.'),var('.self::OVERLAY.')),url("'.$shown['src'].'")';
    }
}
