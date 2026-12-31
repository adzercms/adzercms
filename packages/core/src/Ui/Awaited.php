<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Core\Module\Snapshot;
use Twig\Attribute\AsTwigFunction;

// ACMS-UI-0282
final class Awaited
{
    #[AsTwigFunction('awaited', isSafe: ['html'])]
    public static function attributes(string $url, ?string $id = null, ?string $beside = null, bool $rescan = false): string
    {
        $attributes = array_filter([
            'hx-get' => $url,
            'hx-trigger' => 'load',
            'hx-select' => null === $id ? null : '#'.$id,
            'hx-select-oob' => $beside,
            'hx-target' => 'this',
            'hx-swap' => 'outerHTML',
            'hx-headers' => $rescan ? json_encode([Snapshot::RESCAN => '1'], \JSON_THROW_ON_ERROR) : null,
        ], static fn (?string $value): bool => null !== $value);

        return implode('', array_map(
            static fn (string $name, string $value): string => \sprintf(' %s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES)),
            array_keys($attributes),
            $attributes,
        ));
    }
}
