<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Seo\Page as SeoPage;
use AdzerCMS\Contracts\Seo\PageText;
use AdzerCMS\Contracts\Seo\PageTexts;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Text\TextValues;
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
        private EntityManagerInterface $em,
    ) {
    }

    public function of(SeoPage $page): ?PageText
    {
        $head = self::own($page) ? null : $this->record($page);

        return null === $head ? null : new PageText($this->filled($head->getTitle()), $this->filled($head->getDescription()));
    }

    /** @return list<array{page: SeoPage, path: string, head: ?PageHead}> */
    public function rows(): array
    {
        $heads = $this->heads->all();

        return array_map(
            fn (SeoPage $page): array => ['page' => $page, 'path' => $this->pages->path($page), 'head' => $heads[self::key($page)] ?? null],
            array_values(array_filter($this->pages->all(), static fn (SeoPage $page): bool => !self::own($page))),
        );
    }

    /** @param array<string, mixed> $parameters */
    public function find(string $route, array $parameters): ?SeoPage
    {
        $page = $this->pages->of($route, $parameters);

        return null === $page || self::own($page) ? null : $page;
    }

    public function record(SeoPage $page): ?PageHead
    {
        return $this->heads->findOneBy(['page' => self::key($page)]);
    }

    /** @return array<string, Refusal> */
    public function save(SeoPage $page, string $title, string $description): array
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

        $head = $this->record($page);
        if ('' === $title && '' === $description) {
            if (null !== $head) {
                $this->em->remove($head);
            }
        } else {
            $head ??= new PageHead(self::key($page));
            $head->edit('' === $title ? null : $title, '' === $description ? null : $description);
            $this->em->persist($head);
        }
        $this->em->flush();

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

    private static function key(SeoPage $page): string
    {
        return $page->route.([] === $page->parameters ? '' : '?'.rawurldecode(http_build_query($page->parameters, encoding_type: \PHP_QUERY_RFC3986)));
    }
}
