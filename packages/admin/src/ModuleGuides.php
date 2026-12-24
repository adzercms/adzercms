<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Admin\Controller\GuideController;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Security\ModuleVoter;
use AdzerCMS\Core\Text\Document;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class ModuleGuides
{
    public const string START = 'guide';
    public const string PAGE = '[a-z\d-]+';
    public const string IMAGE = '[a-z\d-]+/[a-z\d-]+\.png';

    private const string DOCS = '/docs/';
    private const string IMAGES = 'images/';
    private const string SOURCE = 'https://github.com/adzercms/adzercms/blob/main/';
    private const string ROOT = '../../../';
    private const string PUBLISHED = '~^'.self::SOURCE.'packages/([a-z\d-]+)/docs/(.+)$~';
    private const string NEIGHBOUR = '~^\.\./\.\./([a-z\d-]+)/docs/(.+)$~';
    private const string ABSOLUTE = '~^(?:[a-z]+:|#)~';

    public function __construct(
        private AssembledModules $assembled,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    public static function written(string $package): bool
    {
        return is_file(self::place($package, self::START).'.md');
    }

    public function link(string $key): ?string
    {
        $guide = $this->assembled->modules()[$key]['guide'] ?? null;

        return null === $guide ? null : $this->urls->generate(GuideController::PAGE, ['key' => $guide]);
    }

    public function page(string $key, string $page, string $language): ?Document
    {
        $packages = array_filter(array_map(static fn (array $module): ?string => $module['package'], $this->assembled->modules()));
        $package = $packages[$key] ?? null;

        return null === $package ? null : Document::read(self::place($package, $page), $language, fn (string $url): ?string => $this->address($package, $packages, $url));
    }

    public function image(string $key, string $name): ?string
    {
        $package = $this->assembled->modules()[$key]['package'] ?? null;
        $path = null === $package ? '' : self::place($package, self::IMAGES.$name);

        return is_file($path) ? $path : null;
    }

    /** @param array<string, string> $packages */
    private function address(string $package, array $packages, string $url): ?string
    {
        [$target, $rest] = match (true) {
            1 === preg_match(self::PUBLISHED, $url, $found) => [Registry::ENGINE.$found[1], $found[2]],
            1 === preg_match(self::NEIGHBOUR, $url, $found) => [strstr($package, '/', true).'/'.$found[1], $found[2]],
            default => [$package, $url],
        };
        $key = array_search($target, $packages, true);
        $absolute = 1 === preg_match(self::ABSOLUTE, $url);
        if (\is_string($key) && 1 === preg_match('~^'.self::IMAGES.'('.self::IMAGE.')$~', $rest, $image)) {
            return $this->urls->generate(GuideController::IMAGE, ['key' => $key, 'name' => $image[1]]);
        }
        if (1 === preg_match('~^('.self::PAGE.')(?:\.[a-z]{2})?\.md(#.+)?$~', $rest, $page)) {
            return match (true) {
                \is_string($key) && is_file(self::place($target, $page[1]).'.md') => $this->urls->generate(GuideController::PAGE, ['key' => $key, 'page' => $page[1]]).($page[2] ?? ''),
                $absolute => $url,
                $target !== $package && $this->authorization->isGranted(ModuleVoter::MANAGE) => $this->urls->generate('admin_modules', ['q' => $target]),
                default => null,
            };
        }

        return match (true) {
            $absolute => $url,
            Registry::engine($package) && str_starts_with($url, self::ROOT) => self::SOURCE.substr($url, \strlen(self::ROOT)),
            default => null,
        };
    }

    private static function place(string $package, string $name): string
    {
        return Registry::path($package).self::DOCS.$name;
    }
}
