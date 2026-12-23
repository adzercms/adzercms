<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Http;

final readonly class RouteKey
{
    public const LENGTH = 512;

    /** @param array<string, string|int> $parameters */
    public static function of(string $route, array $parameters, ?string $fragment = null): string
    {
        return $route
            .([] === $parameters ? '' : '?'.rawurldecode(http_build_query($parameters, encoding_type: \PHP_QUERY_RFC3986)))
            .(null === $fragment ? '' : '#'.$fragment);
    }
}
