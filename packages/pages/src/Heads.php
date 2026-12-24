<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Seo\Page as SeoPage;
use AdzerCMS\Contracts\Seo\PageText;
use AdzerCMS\Contracts\Seo\PageTexts;
use AdzerCMS\Core\Http\RouteKey;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Text\TextValues;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageHead;
use AdzerCMS\Pages\Repository\PageHeadRepository;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class Heads implements PageTexts
{
    public const TITLE = 'title';
    public const DESCRIPTION = 'description';

    private const OWN = [PageController::PAGE, PageController::ROOT];

    public function __construct(
        private PageHeadRepository $heads,
        private PageMap $pages,
        private TextValues $values,
        private Zones $zones,
        private EntityManagerInterface $em,
        private GuardedSave $saves,
    ) {
    }

    public function of(SeoPage $page): ?PageText
    {
        $head = self::own($page) ? null : $this->record($page, $this->zones->current());

        return null === $head ? null : new PageText($this->filled($head->getTitle()), $this->filled($head->getDescription()));
    }

    /** @return list<array{page: SeoPage, path: string, head: ?PageHead}> */
    public function rows(?string $zone): array
    {
        $heads = $this->heads->all($zone);

        return $this->zones->within($zone, fn (): array => array_map(
            fn (SeoPage $page): array => ['page' => $page, 'path' => $this->pages->path($page), 'head' => $heads[self::key($page)] ?? null],
            array_values(array_filter($this->pages->all(), static fn (SeoPage $page): bool => !self::own($page))),
        ));
    }

    /** @param array<string, mixed> $parameters */
    public function find(string $route, array $parameters, ?string $zone): ?SeoPage
    {
        $page = $this->zones->within($zone, fn (): ?SeoPage => $this->pages->of($route, $parameters));

        return null === $page || self::own($page) ? null : $page;
    }

    public function record(SeoPage $page, ?string $zone): ?PageHead
    {
        return $this->heads->findOneBy(['zone' => (string) $zone, 'page' => self::key($page)]);
    }

    public function stored(SeoPage $page, ?string $zone): Stored
    {
        return new Stored(self::name($page, $zone), $this->heads->texts(self::key($page), $zone));
    }

    /** @return array<string, Refusal> */
    public function save(SeoPage $page, ?string $zone, string $title, string $description): array
    {
        return StaleGuard::fields($this->saves->named(self::name($page, $zone), fn (): Stored => $this->stored($page, $zone), fn (): array => $this->write($page, $zone, $title, $description)));
    }

    /** @return array<string, Refusal> */
    private function write(SeoPage $page, ?string $zone, string $title, string $description): array
    {
        $title = trim($title);
        $description = trim($description);
        $refusals = array_filter([
            self::TITLE => mb_strlen($title) > Page::TITLE
                ? new Refusal(t('pages.refusal.head_title', ['limit' => Page::TITLE]))
                : $this->values->refusal($title, t('pages.field.title')),
            self::DESCRIPTION => $this->values->refusal($description, t('pages.field.description')),
        ]);
        if ([] !== $refusals) {
            return $refusals;
        }

        $head = $this->record($page, $zone);
        if ('' === $title && '' === $description) {
            if (null !== $head) {
                $this->em->remove($head);
            }
        } else {
            $head ??= new PageHead(self::key($page), $zone);
            $head->edit('' === $title ? null : $title, '' === $description ? null : $description);
            $this->em->persist($head);
        }

        return [];
    }

    private function filled(?string $text): ?string
    {
        return null === $text ? null : $this->values->fill($text);
    }

    private static function own(SeoPage $page): bool
    {
        return \in_array($page->route, self::OWN, true);
    }

    private static function name(SeoPage $page, ?string $zone): string
    {
        return 'page_head/'.(null === $zone ? '' : $zone.'/').self::key($page);
    }

    private static function key(SeoPage $page): string
    {
        return RouteKey::of($page->route, $page->parameters);
    }
}
