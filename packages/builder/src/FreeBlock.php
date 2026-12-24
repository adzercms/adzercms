<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Ui\WebLink;
use AdzerCMS\Leads\LeadForm;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Anchor;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\BlockStyle;
use AdzerCMS\Pages\Category;
use AdzerCMS\Pages\Equipped;
use AdzerCMS\Pages\Headed;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class FreeBlock implements Block, Equipped, Headed
{
    public const KEY = 'free';
    public const ELEMENTS = 'elements';
    public const MAIN = 'main';
    public const LEVELS = [1, 2, 3];
    public const TEXT = 'text';
    public const PICTURE = 'picture';
    public const VIDEO = 'video';
    public const ICON = 'icon';
    public const BUTTON = 'button';
    public const LINE = 'line';
    public const RECTANGLE = 'rectangle';
    public const CIRCLE = 'circle';
    public const LEAD = 'lead';
    public const BOX = 'box';
    public const GALLERY = 'gallery';
    public const HINT = 'hint';
    public const INTERVALS = [3, 5, 7, 10];

    private const KINDS = [
        self::TEXT => ['paragraphs' => true, 'level' => false],
        self::PICTURE => ['name' => true, 'alt' => false, 'link' => false, 'tab' => false, 'zoom' => false],
        self::GALLERY => ['pictures' => true, 'interval' => false, 'zoom' => false],
        self::VIDEO => ['address' => true],
        self::ICON => ['icon' => true, 'link' => false, 'tab' => false],
        self::HINT => ['icon' => true, 'text' => false, 'picture' => false],
        self::BUTTON => ['label' => true, 'link' => true, 'tab' => false],
        self::LINE => [],
        self::RECTANGLE => ['link' => false, 'tab' => false],
        self::CIRCLE => ['link' => false, 'tab' => false],
        self::LEAD => ['topic' => false],
        self::BOX => ['items' => true, 'link' => false, 'tab' => false],
    ];
    private const RUN = ['text' => true, 'bold' => false, 'italic' => false, 'link' => false, 'tab' => false];
    private const SLIDE = ['name' => true, 'caption' => false];
    private const DEPTH = 32;
    private const PHONE = '/^tel:\+?\d{3,15}$/';
    private const MAIL = 'mailto:';
    private const SPACE = '/\s/';
    private const JSON = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR;

    public function __construct(private ?LeadForm $leads = null)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('builder.block.free');
    }

    public function category(): Category
    {
        return Category::Content;
    }

    public function icon(): string
    {
        return 'shapes';
    }

    public function fields(): array
    {
        return [];
    }

    public function template(): string
    {
        return '@Builder/blocks/free.html.twig';
    }

    public function head(): string
    {
        return '@Builder/blocks/_free_head.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        $tree = self::tree($values);

        return \is_array($tree) ? [self::ELEMENTS => $this->shown($tree, $album), self::MAIN => self::main($tree)] : [self::ELEMENTS => [], self::MAIN => null];
    }

    public function headed(array $values): bool
    {
        $tree = self::tree($values);

        return \is_array($tree) && null !== self::main($tree);
    }

    public function schema(array $values): ?array
    {
        return null;
    }

    public function sources(): array
    {
        return [];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return null;
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>|Refusal
     */
    public function stored(array $values, Album $album): array|Refusal
    {
        $tree = self::tree($values);
        if ($tree instanceof Refusal) {
            return $tree;
        }
        $keys = [];
        $refusal = self::refusal($tree, $keys, $album);

        return match (true) {
            null !== $refusal => $refusal,
            [] === $tree => [],
            default => [self::ELEMENTS => json_encode($tree, self::JSON)],
        };
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_keys(self::KINDS);
    }

    public static function link(string $link): bool
    {
        return 1 !== preg_match(self::SPACE, $link) && (
            Anchor::linked($link)
            || WebLink::valid($link)
            || (str_starts_with($link, self::MAIL) && null !== ContactKind::Email->normalize(substr($link, \strlen(self::MAIL))))
            || 1 === preg_match(self::PHONE, $link)
            || (str_starts_with($link, '/') && !str_starts_with($link, '//'))
        );
    }

    /**
     * @param array<string, string> $values
     *
     * @return list<mixed>|Refusal
     */
    private static function tree(array $values): array|Refusal
    {
        if ([] !== array_diff_key($values, [self::ELEMENTS => true])) {
            return new Refusal(t('builder.refusal.element'));
        }
        try {
            $tree = json_decode($values[self::ELEMENTS] ?? '[]', true, self::DEPTH, self::JSON);
        } catch (\JsonException) {
            return new Refusal(t('builder.refusal.element'));
        }

        return \is_array($tree) && array_is_list($tree) ? $tree : new Refusal(t('builder.refusal.element'));
    }

    /**
     * @param list<mixed>         $nodes
     * @param array<string, true> $keys
     */
    private static function refusal(array $nodes, array &$keys, Album $album, bool $within = false): ?Refusal
    {
        foreach ($nodes as $node) {
            $kind = \is_array($node) ? $node['kind'] ?? null : null;
            $key = \is_array($node) ? $node['key'] ?? null : null;
            $own = \is_string($kind) ? self::KINDS[$kind] ?? null : null;
            if (null === $own || !\is_string($key) || 1 !== preg_match(BlockStyle::ELEMENT, $key) || isset($keys[$key]) || !self::shaped($node, ['kind' => true, 'key' => true, ...$own])) {
                return new Refusal(t('builder.refusal.element'));
            }
            $keys[$key] = true;
            $refusal = self::linked($node, $within) ?? match ($kind) {
                self::TEXT => \in_array($node['level'] ?? self::LEVELS[0], self::LEVELS, true) ? self::text($node['paragraphs'], $within) : new Refusal(t('builder.refusal.element')),
                self::PICTURE => !\is_string($node['name']) || !\is_string($node['alt'] ?? '') ? new Refusal(t('builder.refusal.element'))
                    : self::pictured($node['name'], $album),
                self::GALLERY => match (true) {
                    $within => new Refusal(t('builder.refusal.nested')),
                    isset($node['interval']) && !\in_array($node['interval'], self::INTERVALS, true) => new Refusal(t('builder.refusal.element')),
                    default => self::slides($node['pictures'], $album),
                },
                self::VIDEO => match (true) {
                    !\is_string($node['address']) => new Refusal(t('builder.refusal.element')),
                    $within => new Refusal(t('builder.refusal.nested')),
                    null === Video::player($node['address']) => new Refusal(t('builder.refusal.video')),
                    default => null,
                },
                self::ICON => \in_array($node['icon'], Icons::NAMES, true) ? null : new Refusal(t('builder.refusal.element')),
                self::HINT => match (true) {
                    !\in_array($node['icon'], Icons::NAMES, true) || !\is_string($node['text'] ?? '') || !\is_string($node['picture'] ?? '') => new Refusal(t('builder.refusal.element')),
                    $within => new Refusal(t('builder.refusal.nested')),
                    isset($node['picture']) => self::pictured($node['picture'], $album),
                    '' === trim($node['text'] ?? '') => new Refusal(t('builder.refusal.hint')),
                    default => null,
                },
                self::LEAD => match (true) {
                    !\is_string($node['topic'] ?? '') => new Refusal(t('builder.refusal.element')),
                    $within => new Refusal(t('builder.refusal.nested')),
                    default => null,
                },
                self::BUTTON => !\is_string($node['label']) || '' === trim($node['label']) || !isset($node['link']) ? new Refusal(t('builder.refusal.element')) : null,
                self::BOX => \is_array($node['items']) && array_is_list($node['items']) ? self::refusal($node['items'], $keys, $album, $within || isset($node['link'])) : new Refusal(t('builder.refusal.element')),
                default => null,
            };
            if (null !== $refusal) {
                return $refusal;
            }
        }

        return null;
    }

    private static function pictured(string $name, Album $album): ?Refusal
    {
        return null === $album->path($name) ? new Refusal(t('builder.refusal.picture')) : null;
    }

    private static function slides(mixed $slides, Album $album): ?Refusal
    {
        if (!\is_array($slides) || !array_is_list($slides)) {
            return new Refusal(t('builder.refusal.element'));
        }
        foreach ($slides as $slide) {
            if (!\is_array($slide) || !self::shaped($slide, self::SLIDE) || !\is_string($slide['name']) || !\is_string($slide['caption'] ?? '')) {
                return new Refusal(t('builder.refusal.element'));
            }
            if (null !== ($refusal = self::pictured($slide['name'], $album))) {
                return $refusal;
            }
        }

        return [] === $slides ? new Refusal(t('builder.refusal.gallery')) : null;
    }

    private static function text(mixed $paragraphs, bool $within): ?Refusal
    {
        if (!\is_array($paragraphs) || !array_is_list($paragraphs)) {
            return new Refusal(t('builder.refusal.element'));
        }
        foreach ($paragraphs as $runs) {
            foreach (\is_array($runs) && array_is_list($runs) ? $runs : [null] as $run) {
                if (!\is_array($run) || !self::shaped($run, self::RUN) || !\is_string($run['text']) || '' === $run['text']
                    || !\is_bool($run['bold'] ?? false) || !\is_bool($run['italic'] ?? false)) {
                    return new Refusal(t('builder.refusal.element'));
                }
                if (null !== ($refusal = self::linked($run, $within))) {
                    return $refusal;
                }
            }
        }

        return null;
    }

    /** @param array<array-key, mixed> $node */
    private static function linked(array $node, bool $within): ?Refusal
    {
        [$link, $tab, $zoom] = [$node['link'] ?? null, $node['tab'] ?? null, $node['zoom'] ?? null];

        return match (true) {
            null === $link && null === $tab && null === $zoom => null,
            null === $link ? null !== $tab || true !== $zoom : !\is_string($link) || !\is_bool($tab ?? false) || null !== $zoom => new Refusal(t('builder.refusal.element')),
            $within => new Refusal(t('builder.refusal.nested')),
            \is_string($link) && !self::link($link) => new Refusal(t('builder.refusal.link', ['link' => $link])),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $node
     * @param array<string, bool>     $own
     */
    private static function shaped(array $node, array $own): bool
    {
        return [] === array_diff_key($node, $own) && [] === array_diff_key(array_filter($own), $node);
    }

    /** @param array<array-key, mixed> $nodes */
    private static function main(array $nodes): ?string
    {
        foreach ($nodes as $node) {
            $found = match (true) {
                !\is_array($node) => null,
                \is_array($node['items'] ?? null) => self::main($node['items']),
                self::LEVELS[0] === ($node['level'] ?? null) && [] !== ($node['paragraphs'] ?? []) && \is_string($node['key'] ?? null) => $node['key'],
                default => null,
            };
            if (null !== $found) {
                return $found;
            }
        }

        return null;
    }

    /** @return list<array{picture: array{src: string, width: int, height: int}, caption: string}> */
    private static function hung(mixed $slides, Album $album): array
    {
        $hung = [];
        foreach (\is_array($slides) ? $slides : [] as $slide) {
            [$name, $caption] = \is_array($slide) ? [$slide['name'] ?? null, $slide['caption'] ?? ''] : [null, ''];
            $picture = \is_string($name) ? $album->shown($name) : null;
            if (null !== $picture && \is_string($caption)) {
                $hung[] = ['picture' => $picture, 'caption' => $caption];
            }
        }

        return $hung;
    }

    /**
     * @param list<mixed> $nodes
     *
     * @return list<array<string, mixed>>
     */
    private function shown(array $nodes, Album $album): array
    {
        $shown = [];
        foreach ($nodes as $node) {
            if (!\is_array($node)) {
                continue;
            }
            $shown[] = match ($node['kind'] ?? null) {
                self::PICTURE => $node + ['picture' => \is_string($node['name'] ?? null) ? $album->shown($node['name']) : null, 'alt' => ''],
                self::GALLERY => $node + ['slides' => self::hung($node['pictures'] ?? null, $album)],
                self::HINT => ['picture' => \is_string($node['picture'] ?? null) ? $album->shown($node['picture']) : null] + $node + ['text' => ''],
                self::VIDEO => $node + ['player' => \is_string($node['address'] ?? null) ? Video::player($node['address']) : null],
                self::LEAD => $node + ['form' => $this->leads?->inline(\is_string($node['topic'] ?? null) ? $node['topic'] : null)],
                self::BOX => ['items' => $this->shown(\is_array($node['items'] ?? null) ? array_values($node['items']) : [], $album)] + $node,
                default => $node,
            };
        }

        return $shown;
    }
}
