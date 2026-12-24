<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Core\Account\Hostname;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\Routing\RequestContext;

final class TrustedHosts implements EnvVarProcessorInterface
{
    public const PATTERN = '%env('.self::PROCESSOR.':default::SYMFONY_TRUSTED_HOSTS)%';

    private const PROCESSOR = 'trusted_hosts';
    private const ADDRESSES = ['DEFAULT_URI', 'default::SITE_URI'];
    private const ZONES = 'default::SITE_ZONES';
    private const SEPARATOR = '/\s*+,\s*+(?![^{]*})/';

    public static function getProvidedTypes(): array
    {
        return [self::PROCESSOR => 'string'];
    }

    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        $own = array_map(
            static fn (string $uri): string => '^'.preg_quote(Hostname::ascii(RequestContext::fromUri($uri)->getHost())).'$',
            [
                ...array_filter(array_map(static fn (string $address): string => (string) $getEnv($address), self::ADDRESSES)),
                ...array_values(Hosts::addresses((string) $getEnv(self::ZONES))),
            ],
        );

        return implode('|', [...$own, ...preg_split(self::SEPARATOR, (string) $getEnv($name), flags: \PREG_SPLIT_NO_EMPTY) ?: []]);
    }
}
