<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Composer\Repositories;
use AdzerCMS\Core\Composer\Source;
use AdzerCMS\Core\Module\Marks;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Store;
use AdzerCMS\Core\Tests\HttpAnswers;
use Composer\MetadataMinifier\MetadataMinifier;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

trait CatalogAnswers
{
    private const BUYER = 'buyer';

    /** @var array<string, mixed>|null */
    private ?array $root = null;

    /** @var array<string, array<string, mixed>> */
    private array $pages = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $packages = [];

    /** @var array<string, array<string, list<array<string, mixed>>>> */
    private array $hosted = [];

    /** @var array<string, list<string>> */
    private array $collection = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $sold = [];

    /** @var list<string> */
    private array $bought = [];

    /** @var list<string> */
    private array $unavailable = [];

    private int $refused = 0;

    /** @var array<string, ?string> */
    private array $authorized = [];

    /** @var array<string, array<string, array{version: string, outcome: string}>>|null */
    private ?array $registry = [];

    /** @var array<string, list<array<string, mixed>>|null> */
    private array $stores = [Store::DEFAULT => []];

    /** @var list<string> */
    private array $unchanged = [];

    /** @var array<string, ?string> */
    private array $pictures = [];

    /** @var list<string> */
    private array $pictured = [];

    private function answerCatalog(): void
    {
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options): MockResponse {
            $this->authorized[Source::origin($url)] = $options['normalized_headers']['authorization'][0] ?? null;
            if ($this->refused > 0) {
                --$this->refused;

                return new MockResponse('', ['http_code' => 503]);
            }
            if (array_any($this->unavailable, static fn (string $repository): bool => str_starts_with($url, $repository.'/'))) {
                return new MockResponse('', ['http_code' => 503]);
            }
            foreach ($this->hosted as $repository => $packages) {
                if (str_starts_with($url, $repository.'/')) {
                    return $repository.'/packages.json' === $url
                        ? new JsonMockResponse(['metadata-url' => '/p2/%package%.json', 'available-packages' => array_keys($packages)])
                        : self::minified($packages, substr($url, \strlen($repository.'/p2/'), -5));
                }
            }

            return match (true) {
                \array_key_exists($url, $this->pictures) => $this->pictureAnswer($url),
                Marks::REGISTRY === $url => null === $this->registry ? new MockResponse('', ['http_code' => 503]) : new JsonMockResponse($this->registry),
                \array_key_exists($url, $this->stores) => $this->store($url, $options['normalized_headers']['if-none-match'][0] ?? null),
                Opotopo::COLLECTION.'/packages.json' === $url => new JsonMockResponse([] === $this->collection ? ['packages' => []] : ['metadata-url' => Opotopo::REPOSITORY.'/p2/%package%.json', ...$this->collection]),
                str_starts_with($url, Opotopo::REPOSITORY.'/archives/') => $this->archiveAnswer($url, $options['normalized_headers']['authorization'][0] ?? null),
                str_starts_with($url, Opotopo::REPOSITORY.'/p2/') => self::minified($this->sold, substr($url, \strlen(Opotopo::REPOSITORY.'/p2/'), -5)),
                Repositories::PACKAGIST.'/packages.json' === $url => null === $this->root ? new MockResponse('', ['http_code' => 503]) : new JsonMockResponse($this->root),
                isset($this->pages[$url]) => new JsonMockResponse($this->pages[$url]),
                str_starts_with($url, Repositories::PACKAGIST.'/p2/') => self::minified($this->packages, substr($url, \strlen(Repositories::PACKAGIST.'/p2/'), -5)),
                default => self::fail(\sprintf('unexpected request %s', $url)),
            };
        });
    }

    private function pictureAnswer(string $url): MockResponse
    {
        $this->pictured[] = $url;

        return new MockResponse($this->pictures[$url] ?? '', ['http_code' => null === $this->pictures[$url] ? 404 : 200]);
    }

    private function store(string $url, ?string $condition): MockResponse
    {
        $extensions = $this->stores[$url];
        if (null === $extensions) {
            return new MockResponse('', ['http_code' => 503]);
        }
        $etag = '"'.hash('xxh128', serialize($extensions)).'"';
        if ('If-None-Match: '.$etag === $condition) {
            $this->unchanged[] = $url;

            return new MockResponse('', ['http_code' => 304]);
        }

        return new JsonMockResponse(['extensions' => $extensions], ['response_headers' => ['ETag' => $etag]]);
    }

    /** @param list<string> $names */
    private function listed(array $names): void
    {
        $this->root = ['metadata-url' => '/p2/%package%.json', 'available-packages' => $names];
    }

    /**
     * @param array<string, string> $provide
     * @param list<string>          $categories
     * @param array<string, string> $translations
     * @param array<string, string> $opotopo
     */
    private function offer(string $name, string $version, string $type = Registry::TYPE, array $provide = [], array $categories = [], array $translations = [], array $opotopo = []): void
    {
        $this->packages[$name] = [array_replace_recursive(self::manifest($name, $version, $type, $provide, $categories, $translations), ['extra' => ['opotopo' => $opotopo]])];
    }

    private function needs(string $name, string ...$required): void
    {
        $this->packages[$name][0]['require'] = array_fill_keys($required, '*');
    }

    private function branch(string $name, string $alias, ?string $reference = null, string $type = Registry::TYPE): void
    {
        $this->packages[$name] ??= [];
        $this->packages[$name.'~dev'] = [['default-branch' => true] + array_replace_recursive(self::manifest($name, 'dev-main', $type), [
            'extra' => ['branch-alias' => ['dev-main' => $alias]],
            'source' => ['reference' => $reference ?? self::commit($name, 'dev-main')],
        ])];
    }

    private function sell(string $name, string $version, ?string $price = null): void
    {
        $this->sold[$name] = [array_replace_recursive(self::manifest($name, $version), [
            'dist' => ['type' => 'zip', 'url' => self::archiveOf($name)],
            'extra' => ['opotopo' => ['price' => $price]],
        ])];
    }

    private static function archiveOf(string $name): string
    {
        return Opotopo::REPOSITORY.'/archives/'.strtr($name, '/', '-').'.zip';
    }

    private function archiveAnswer(string $url, ?string $authorization): MockResponse
    {
        $bought = array_any($this->bought, static fn (string $name): bool => self::archiveOf($name) === $url);

        return new MockResponse('', ['http_code' => $bought && 'Authorization: Bearer '.self::BUYER === $authorization ? 302 : 403]);
    }

    private function host(string $repository, string $name, string $version): void
    {
        $this->hosted[$repository][$name] = [self::manifest($name, $version)];
    }

    private function mark(string $name, string $reference, string $outcome = Marks::PASSED): void
    {
        $this->registry[$name][$reference] = ['version' => '1.0.0', 'outcome' => $outcome];
    }

    private static function commit(string $name, string $version): string
    {
        return sha1($name.'@'.$version);
    }

    /** @param array<string, string> $entries */
    private function archive(array $entries): UploadedFile
    {
        $path = \sprintf('%s/scratch/%s.zip', self::parameter('adzercms.files_dir'), bin2hex(random_bytes(4)));
        (new Filesystem())->mkdir(\dirname($path));
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($entries as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($path, basename($path), null, null, true);
    }

    /**
     * @param array<string, string> $provide
     * @param list<string>          $categories
     * @param array<string, string> $translations
     *
     * @return array<string, mixed>
     */
    private static function manifest(string $name, string $version, string $type = Registry::TYPE, array $provide = [], array $categories = [], array $translations = []): array
    {
        return [
            'name' => $name,
            'description' => 'Package '.$name,
            'version' => $version,
            'type' => $type,
            'provide' => $provide,
            'homepage' => 'https://'.strtr($name, '/', '-').'.example.test',
            'source' => ['type' => 'git', 'url' => 'https://git.example.test/'.$name, 'reference' => self::commit($name, $version)],
            'extra' => ['adzercms' => ['categories' => $categories, 'description' => $translations]],
        ];
    }

    /** @param array<string, list<array<string, mixed>>> $packages */
    private static function minified(array $packages, string $file): MockResponse
    {
        return isset($packages[$file])
            ? new JsonMockResponse(['minified' => 'composer/2.0', 'packages' => [explode('~', $file)[0] => MetadataMinifier::minify($packages[$file])]])
            : new MockResponse('', ['http_code' => 404]);
    }
}
