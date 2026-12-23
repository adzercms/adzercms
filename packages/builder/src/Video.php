<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Contracts\Ui\ContentSource;
use Symfony\Component\HttpFoundation\Request;

final readonly class Video implements ContentSource
{
    public const PLAYERS = [
        '^https?://(?:www\.|m\.)?(?:vkvideo\.ru|vk\.com|vk\.ru)/video_ext\.php\?(?=\S*\boid=(-?\d+))(?=\S*\bid=(\d+))(?:\S*\bhash=(\w+))?\S*$' => 'https://vkvideo.ru/video_ext.php?oid=$1&id=$2&hash=$3',
        '^https?://(?:www\.|m\.)?(?:vkvideo\.ru|vk\.com|vk\.ru)/\S*(?:video|clip)(-?\d+)_(\d+)\S*$' => 'https://vkvideo.ru/video_ext.php?oid=$1&id=$2',
        '^https?://(?:www\.|m\.)?rutube\.ru/(?:(?:live/)?video(?:/private)?|shorts|play/embed)/([0-9a-f]{32})/?(?:\?(?:\S*&)?p=([\w-]+))?\S*$' => 'https://rutube.ru/play/embed/$1/?p=$2',
    ];
    private const ORIGIN = '~^(https://[^/]+)/.*$~';

    public function sources(Request $request): array
    {
        return [self::FRAME => array_values(array_unique(preg_replace(self::ORIGIN, '$1', array_values(self::PLAYERS))))];
    }

    public static function player(string $address): ?string
    {
        foreach (self::PLAYERS as $pattern => $player) {
            $played = preg_replace('~'.$pattern.'~D', $player, $address, 1, $count);
            if (1 === $count) {
                return $played;
            }
        }

        return null;
    }
}
