<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Asset;

use Symfony\Component\AssetMapper\ImportMap\Resolver\JsDelivrEsmResolver;
use Symfony\Component\AssetMapper\ImportMap\Resolver\PackageResolverInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class LibraryResolver implements PackageResolverInterface
{
    /** @param array<string, list<string>> $files */
    public function __construct(private PackageResolverInterface $resolver, private HttpClientInterface $client, private array $files)
    {
    }

    public function resolvePackages(array $packagesToRequire): array
    {
        return $this->resolver->resolvePackages($packagesToRequire);
    }

    public function downloadPackages(array $importMapEntries, ?callable $progressCallback = null): array
    {
        $packages = $this->resolver->downloadPackages($importMapEntries, $progressCallback);
        $responses = [];
        foreach (array_intersect_key($importMapEntries, $this->files) as $name => $entry) {
            foreach ($this->files[$name] as $file) {
                $responses[$name][$file] = $this->client->request('GET', \sprintf(JsDelivrEsmResolver::URL_PATTERN_DIST_CSS, $entry->getPackageName(), $entry->version, '/'.$file));
            }
        }
        foreach ($packages as $name => $package) {
            foreach ($responses[$name] ?? [] as $file => $response) {
                $package['extraFiles'][$file] = $response->getContent();
            }
            $packages[$name] = $package;
        }

        return $packages;
    }
}
