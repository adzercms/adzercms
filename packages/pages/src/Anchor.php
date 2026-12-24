<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Pages\Entity\BlockRecord;

use function Symfony\Component\Translation\t;

final class Anchor
{
    public const LEAD = '#lead';
    public const MARK = '#';

    private const NUMBERED = 'block-';
    private const NAME = '[a-z](?:-?[a-z0-9])*';

    public static function of(BlockRecord $block): string
    {
        return $block->getAnchor() ?? self::NUMBERED.$block->getId();
    }

    public static function linked(string $link): bool
    {
        return 1 === preg_match('/^'.self::MARK.self::NAME.'$/D', $link);
    }

    /**
     * @param array<string, string> $values
     * @param array<int, int>       $numbers
     *
     * @return array<string, string>
     */
    public static function renumbered(array $values, array $numbers): array
    {
        $lead = self::MARK.self::NUMBERED;

        return array_map(static fn (string $value): string => (string) preg_replace_callback(
            '/'.$lead.'(\d+)/',
            static fn (array $link): string => isset($numbers[(int) $link[1]]) ? $lead.$numbers[(int) $link[1]] : $link[0],
            $value,
        ), $values);
    }

    /** @param list<string> $names */
    public static function refusal(array $names): ?Refusal
    {
        $taken = [];
        foreach ($names as $name) {
            if ('' === $name) {
                continue;
            }
            if (!self::named($name)) {
                return new Refusal(t('pages.refusal.anchor', ['name' => $name, 'limit' => BlockRecord::ANCHOR]));
            }
            if (isset($taken[$name])) {
                return new Refusal(t('pages.refusal.anchor_taken', ['name' => $name]));
            }
            $taken[$name] = true;
        }

        return null;
    }

    private static function named(string $name): bool
    {
        return \strlen($name) <= BlockRecord::ANCHOR
            && self::linked(self::MARK.$name)
            && self::LEAD !== self::MARK.$name
            && 1 !== preg_match('/^'.self::NUMBERED.'\d+$/D', $name);
    }
}
