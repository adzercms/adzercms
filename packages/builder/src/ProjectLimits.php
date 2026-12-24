<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Contracts\Refusal;

use function Symfony\Component\Translation\t;

final class ProjectLimits
{
    public const PAGES = 50;
    public const PICTURES = 200;
    public const SIZE = 2;
    public const MEGABYTE = 1048576;

    public static function pages(int $count): ?Refusal
    {
        return $count > self::PAGES ? new Refusal(t('builder.refusal.pages', ['limit' => self::PAGES])) : null;
    }

    public static function pictures(int $count): ?Refusal
    {
        return $count > self::PICTURES ? new Refusal(t('builder.refusal.pictures', ['limit' => self::PICTURES])) : null;
    }

    /** @param iterable<array{values: array<string, string>, style: array<string, array<string, array<string, string>>>}> $blocks */
    public static function size(iterable $blocks): ?Refusal
    {
        $size = 0;
        foreach ($blocks as $block) {
            $size += \strlen(json_encode($block['values'], \JSON_THROW_ON_ERROR)) + \strlen(json_encode($block['style'], \JSON_THROW_ON_ERROR));
        }

        return $size > self::SIZE * self::MEGABYTE ? new Refusal(t('builder.refusal.size', ['megabytes' => self::SIZE])) : null;
    }
}
