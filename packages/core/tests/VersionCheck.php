<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use AdzerCMS\Core\Composer\Package;
use AdzerCMS\Core\Composer\Repositories;
use AdzerCMS\Core\Composer\Source;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Sources;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class VersionCheck
{
    public const MATRIX = 256;

    public function __construct(private Repositories $repositories, private HttpClientInterface $http, private ?string $token = null)
    {
    }

    /**
     * @param array<mixed> $registry
     *
     * @return list<array{package: string, version: string, require: string, reference: string, repository: string}>
     */
    public function pending(array $registry): array
    {
        $records = self::records($registry);
        $pending = [];
        foreach ($this->published() as $name => $published) {
            $offered = $published['offered'];
            if (null !== $offered && !isset($records[$name][$offered['reference']])) {
                $pending[] = ['package' => $name, ...$offered];
            }
        }

        return \array_slice($pending, 0, self::MATRIX);
    }

    /**
     * @param array<mixed> $registry
     * @param array<mixed> $pending
     * @param array<mixed> $outcomes
     *
     * @return array<string, array<string, array{version: string, outcome: string}>>
     */
    public function record(array $registry, array $pending, array $outcomes): array
    {
        $records = self::records($registry);
        $checked = [];
        foreach ($outcomes as $outcome) {
            if (\is_array($outcome) && \is_string($outcome['package'] ?? null) && \is_string($outcome['outcome'] ?? null)) {
                $checked[$outcome['package']] = $outcome['outcome'];
            }
        }
        foreach ($pending as $version) {
            if (\is_array($version) && \is_string($version['package'] ?? null) && \is_string($version['version'] ?? null) && \is_string($version['reference'] ?? null) && isset($checked[$version['package']])) {
                $records[$version['package']][$version['reference']] = ['version' => $version['version'], 'outcome' => $checked[$version['package']]];
            }
        }

        $published = $this->published();
        $kept = [];
        foreach ($records as $name => $versions) {
            $versions = array_intersect_key($versions, array_flip($published[$name]['references'] ?? []));
            if ([] !== $versions) {
                ksort($versions, \SORT_STRING);
                $kept[$name] = $versions;
            }
        }
        ksort($kept, \SORT_STRING);

        return $kept;
    }

    /** @return array<string, array{offered: ?array{version: string, require: string, reference: string, repository: string}, references: list<string>}> */
    private function published(): array
    {
        $published = [];
        foreach (Sources::BASE as $url) {
            $source = new Source($url, null, Source::origin($url) === Source::origin(Opotopo::API) ? $this->token : null);
            $names = $this->repositories->names($source, Registry::TYPE);
            $answers = null === $names ? null : $this->repositories->answers($source, array_values(array_diff($names, array_keys($published))));
            if (null === $answers) {
                throw new \RuntimeException(\sprintf('%s is unavailable', $url));
            }

            foreach ($answers as $name => [$tagged, $branches]) {
                $stable = Package::of($name, $tagged);
                $package = $stable ?? Package::branch($name, $branches);
                $published[$name] = [
                    'offered' => null !== $package && null !== $package->reference && Registry::TYPE === $package->type && $this->opens($package, $source)
                        ? ['version' => $package->version, 'require' => null === $stable ? $package->version.'#'.$package->reference : $package->version, 'reference' => $package->reference, 'repository' => $url]
                        : null,
                    'references' => [...Package::references($name, $tagged), ...Package::references($name, $branches)],
                ];
            }
        }
        ksort($published);

        return $published;
    }

    private function opens(Package $package, Source $source): bool
    {
        if (null === $package->price) {
            return true;
        }
        if (null === $package->archive) {
            return false;
        }

        try {
            $response = $this->http->request('GET', $package->archive, ['max_redirects' => 0, ...$source->options($package->archive)]);
            $status = $response->getStatusCode();
            $response->cancel();
        } catch (ExceptionInterface $failure) {
            throw new \RuntimeException(\sprintf('%s is unavailable', $package->archive), previous: $failure);
        }
        if ($status >= 500) {
            throw new \RuntimeException(\sprintf('%s is unavailable', $package->archive));
        }

        return $status < 400;
    }

    /**
     * @param array<mixed> $registry
     *
     * @return array<string, array<string, array{version: string, outcome: string}>>
     */
    private static function records(array $registry): array
    {
        $records = [];
        foreach ($registry as $name => $versions) {
            foreach (\is_array($versions) ? $versions : [] as $reference => $record) {
                if (\is_array($record) && \is_string($record['version'] ?? null) && \is_string($record['outcome'] ?? null)) {
                    $records[(string) $name][(string) $reference] = ['version' => $record['version'], 'outcome' => $record['outcome']];
                }
            }
        }

        return $records;
    }
}
