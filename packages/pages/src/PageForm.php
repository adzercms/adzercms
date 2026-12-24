<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Text\TextValues;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Pages\Controller\Admin\SiteController;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Entity\PagePath;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Repository\PagePathRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

use function Symfony\Component\Translation\t;

final readonly class PageForm
{
    public const TITLE = 'title';
    public const PATH = 'path';
    public const SOURCE = 'source';
    public const FORMER = 'former';
    public const DESCRIPTION = 'description';
    public const PUBLISHED = 'published';
    public const MENU_LABEL = 'menu_label';
    public const CARD = 'card';
    public const HEADER_HIDDEN = 'header_hidden';
    public const FOOTER_HIDDEN = 'footer_hidden';
    public const UNINDEXED = 'unindexed';

    private const SETTINGS = [self::TITLE, self::PATH, self::FORMER, self::DESCRIPTION, self::PUBLISHED, self::MENU_LABEL, self::CARD, self::HEADER_HIDDEN, self::FOOTER_HIDDEN, self::UNINDEXED];
    private const ON = '1';

    public function __construct(
        private PageRepository $pages,
        private PagePathRepository $paths,
        private PageBlockRepository $blocks,
        private Pictures $pictures,
        private RouterInterface $router,
        private Hosts $hosts,
        private Zones $zones,
        private EntityManagerInterface $em,
        private TextValues $values,
        private GuardedSave $saves,
    ) {
    }

    /**
     * @param InputBag<string> $input
     *
     * @return Page|array<string, Refusal>
     */
    public function add(InputBag $input, ?string $zone): Page|array
    {
        $title = $this->title($input->getString(self::TITLE));
        $path = $this->path($input->getString(self::PATH), null, $zone);
        $source = $input->getString(self::SOURCE);
        $original = '' === $source ? null : $this->originals($zone)[(int) $source] ?? new Refusal(t('pages.refusal.source'));
        if ($title instanceof Refusal || $path instanceof Refusal || $original instanceof Refusal) {
            return self::refusals([self::TITLE => $title, self::PATH => $path, self::SOURCE => $original instanceof Refusal ? $original : null]);
        }

        return $this->em->wrapInTransaction(function () use ($title, $path, $zone, $original): Page {
            [$page] = $this->append([[$title, $path]], $zone);
            if (null !== $original) {
                $this->repeat($original, $page);
            }

            return $page;
        });
    }

    /** @return array<int, Page> */
    public function originals(?string $zone): array
    {
        if (null === $zone) {
            return [];
        }
        $held = array_map(static fn (Page $page): string => $page->getPath(), $this->pages->ordered($zone));
        $originals = [];
        foreach ($this->pages->ordered(null) as $page) {
            if (!\in_array($page->getPath(), $held, true)) {
                $originals[(int) $page->getId()] = $page;
            }
        }

        return $originals;
    }

    private function repeat(Page $original, Page $page): void
    {
        $page->repeat($original);
        $copies = [];
        foreach ($this->blocks->of($original) as $block) {
            $copy = new PageBlock($page, $block->getType(), $block->getValues());
            $copy->restyle($block->getStyle());
            $copy->mark((string) $block->getAnchor(), $block->isWindowed());
            $copy->place($block->getPosition());
            $this->em->persist($copy);
            $copies[(int) $block->getId()] = $copy;
        }
        $this->em->flush();
        $numbers = array_map(static fn (PageBlock $copy): int => (int) $copy->getId(), $copies);
        foreach ($copies as $copy) {
            $copy->fill(Anchor::renumbered($copy->getValues(), $numbers));
        }
    }

    /**
     * @param list<array{string, string}> $pages
     *
     * @return list<Page>
     */
    public function append(array $pages, ?string $zone = null): array
    {
        $count = $this->pages->count(['zone' => (string) $zone]);
        $added = [];
        foreach ($pages as [$title, $path]) {
            $page = new Page($title, $path, $zone);
            $page->place(++$count);
            $this->em->persist($page);
            $this->release($path, $zone);
            $added[] = $page;
        }

        return $added;
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string>
     */
    public function taken(array $paths, ?string $zone): array
    {
        $held = array_map(static fn (Page $page): string => $page->getPath(), $this->pages->holding($paths, $zone));

        return array_values(array_filter($paths, fn (string $path): bool => \in_array($path, $held, true) || $this->routed($path, $zone)));
    }

    /**
     * @param InputBag<string> $input
     *
     * @return array<string, Refusal>
     */
    public function save(Page $page, InputBag $input, ?UploadedFile $card): array
    {
        $before = (string) $page->getCard();
        $refusals = StaleGuard::fields($this->saves->record(
            $page,
            fn (): Stored => $this->stored($page),
            fn (): array => $this->write($page, $input, $card),
            SiteController::PAGE,
            ['id' => (int) $page->getId()],
        ));
        if ([] === $refusals) {
            $this->pictures->drop(array_diff([$before], [(string) $page->getCard()]));
        }

        return $refusals;
    }

    public function stored(Page $page): Stored
    {
        return new Stored('page/'.$page->getId(), $this->settings($page));
    }

    /**
     * @param InputBag<string> $input
     *
     * @return array<string, Refusal>
     */
    private function write(Page $page, InputBag $input, ?UploadedFile $card): array
    {
        $unfit = null === $card ? null : Photos::refusal([$card]);
        if (null !== $unfit) {
            return [self::CARD => $unfit];
        }

        $entered = [];
        foreach (self::SETTINGS as $field) {
            $entered[$field] = $input->getString($field);
        }
        $refusals = $this->change($page, $entered);
        if ([] !== $refusals) {
            return $refusals;
        }
        if (null !== $card) {
            $page->picture($this->pictures->store($card));
        }

        return [];
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, Refusal>
     */
    public function change(Page $page, array $input): array
    {
        $title = $this->title($input[self::TITLE] ?? '');
        $path = $this->path($input[self::PATH] ?? '', $page, $page->getZone());
        $former = $path instanceof Refusal ? [] : $this->former($input[self::FORMER] ?? '', $page, $path);
        $description = trim($input[self::DESCRIPTION] ?? '');
        $unknown = $this->values->refusal($description, t('pages.field.description'));
        $label = trim($input[self::MENU_LABEL] ?? '');
        $long = mb_strlen($label) > Page::MENU ? new Refusal(t('pages.refusal.menu_label', ['limit' => Page::MENU])) : null;
        $card = $input[self::CARD] ?? '';
        $lost = '' !== $card && null === $this->pictures->path($card) ? new Refusal(t('pages.refusal.picture', ['field' => t('pages.field.card')])) : null;
        if ($title instanceof Refusal || $path instanceof Refusal || $former instanceof Refusal || null !== $unknown || null !== $long || null !== $lost) {
            return self::refusals([self::TITLE => $title, self::PATH => $path, self::FORMER => $former instanceof Refusal ? $former : null, self::DESCRIPTION => $unknown, self::MENU_LABEL => $long, self::CARD => $lost]);
        }

        if ($path !== $page->getPath()) {
            $former = array_values(array_unique([...$former, $page->getPath()]));
            $this->release($path, $page->getZone());
        }
        $this->keep($page, $former);
        $page->edit(
            $title,
            $path,
            '' === $description ? null : $description,
            self::ON === ($input[self::PUBLISHED] ?? ''),
            '' === $label ? null : $label,
        );
        $page->picture('' === $card ? null : $card);
        $page->present(self::ON === ($input[self::HEADER_HIDDEN] ?? ''), self::ON === ($input[self::FOOTER_HIDDEN] ?? ''), self::ON === ($input[self::UNINDEXED] ?? ''));

        return [];
    }

    /** @return array<string, string> */
    public function settings(Page $page): array
    {
        return [
            self::TITLE => $page->getTitle(),
            self::PATH => $page->getPath(),
            self::FORMER => implode("\n", array_map(static fn (PagePath $former): string => $former->getPath(), $this->paths->of($page))),
            self::DESCRIPTION => $page->getDescription() ?? '',
            self::PUBLISHED => $page->isPublished() ? self::ON : '',
            self::MENU_LABEL => $page->getMenuLabel() ?? '',
            self::CARD => $page->getCard() ?? '',
            self::HEADER_HIDDEN => $page->isHeaderHidden() ? self::ON : '',
            self::FOOTER_HIDDEN => $page->isFooterHidden() ? self::ON : '',
            self::UNINDEXED => $page->isUnindexed() ? self::ON : '',
        ];
    }

    public function title(string $input): string|Refusal
    {
        $title = trim($input);
        if ('' === $title || mb_strlen($title) > Page::TITLE) {
            return new Refusal(t('pages.refusal.title', ['limit' => Page::TITLE]));
        }

        return $this->values->refusal($title, t('pages.field.title')) ?? $title;
    }

    public function drop(Page $page): void
    {
        $names = [...PhotoAlbum::records($this->blocks->of($page)), (string) $page->getCard()];
        $this->em->remove($page);
        $this->em->flush();
        $this->pictures->drop($names);
    }

    /** @param list<int> $moved */
    public function arrange(array $moved, ?string $zone): void
    {
        Order::place($this->pages->ordered($zone), $moved);
        $this->em->flush();
    }

    /**
     * @param array<string, string|Refusal|null> $fields
     *
     * @return array<string, Refusal>
     */
    private static function refusals(array $fields): array
    {
        return array_filter($fields, static fn (string|Refusal|null $field): bool => $field instanceof Refusal);
    }

    private function path(string $input, ?Page $page, ?string $zone): string|Refusal
    {
        $path = Page::parse($input);
        if (null === $path) {
            return new Refusal(t('pages.refusal.path'));
        }

        $holder = $this->pages->holding([$path], $zone)[0] ?? null;
        if (null !== $holder && $holder !== $page) {
            return new Refusal(t('pages.refusal.path_page', ['path' => $path, 'title' => $holder->getTitle()]));
        }

        return $this->routed($path, $zone) ? new Refusal(t('pages.refusal.path_route', ['path' => $path])) : $path;
    }

    /** @return list<string>|Refusal */
    private function former(string $input, Page $page, string $path): array|Refusal
    {
        $former = [];
        foreach (preg_split('/\R/u', $input) ?: [] as $line) {
            $line = trim($line);
            $parsed = '' === $line ? $path : Page::parse($line, Page::FORMER);
            if (null === $parsed) {
                return new Refusal(t('pages.refusal.former', ['path' => $line]));
            }
            if ($parsed !== $path) {
                $former[$parsed] = $parsed;
            }
        }
        $former = array_values($former);
        $zone = $page->getZone();

        foreach ($this->pages->holding($former, $zone) as $holder) {
            if ($holder !== $page) {
                return new Refusal(t('pages.refusal.path_page', ['path' => $holder->getPath(), 'title' => $holder->getTitle()]));
            }
        }
        foreach ($this->paths->held($former, $zone) as $held) {
            if ($held->getPage() !== $page) {
                return new Refusal(t('pages.refusal.path_former', ['path' => $held->getPath(), 'title' => $held->getPage()->getTitle()]));
            }
        }
        $routed = array_find($former, fn (string $path): bool => $this->routed($path, $zone));

        return null === $routed ? $former : new Refusal(t('pages.refusal.path_route', ['path' => $routed]));
    }

    /** @param list<string> $paths */
    private function keep(Page $page, array $paths): void
    {
        foreach ($this->paths->of($page) as $kept) {
            if (\in_array($kept->getPath(), $paths, true)) {
                $paths = array_values(array_diff($paths, [$kept->getPath()]));
            } else {
                $this->em->remove($kept);
            }
        }
        foreach ($paths as $path) {
            $this->em->persist(new PagePath($page, $path));
        }
    }

    private function release(string $path, ?string $zone): void
    {
        foreach ($this->paths->held([$path], $zone) as $former) {
            $this->em->remove($former);
        }
    }

    private function routed(string $path, ?string $zone): bool
    {
        return Page::ROOT !== $path && $this->zones->within($zone, function () use ($path): bool {
            $own = $this->router->getContext();
            $site = $this->hosts->target(Hosts::SITE, $own) ?? clone $own;
            try {
                return PageController::PAGE !== Hosts::match($this->router, $site->setMethod(Request::METHOD_GET), $path)['_route'];
            } catch (ResourceNotFoundException) {
                return false;
            } catch (MethodNotAllowedException) {
                return true;
            }
        });
    }
}
