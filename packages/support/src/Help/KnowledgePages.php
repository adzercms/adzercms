<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Help;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Support\Controller\KnowledgeBaseController;
use AdzerCMS\Support\Entity\HelpArticle;
use AdzerCMS\Support\Entity\HelpCategory;
use AdzerCMS\Support\Repository\HelpArticleRepository;

use function Symfony\Component\Translation\t;

final readonly class KnowledgePages implements Pages
{
    private const SOURCES = [HelpCategory::class, HelpArticle::class];

    public function __construct(private HelpArticleRepository $articles)
    {
    }

    public function pages(): array
    {
        $contents = new Page(KnowledgeBaseController::CONTENTS, t('support.help.title'), sources: self::SOURCES);

        return [
            new PageSet(
                KnowledgeBaseController::CONTENTS,
                fn (): array => $this->articles->anyPublished() ? [$contents] : [],
                fn (): ?Page => $this->articles->anyPublished() ? $contents : null,
                sources: self::SOURCES,
            ),
            new PageSet(
                KnowledgeBaseController::ARTICLE,
                fn (): array => array_map(self::article(...), $this->articles->contents()),
                function (array $parameters): ?Page {
                    $article = $this->articles->published($parameters['category'] ?? '', $parameters['article'] ?? '');

                    return null === $article ? null : self::article($article);
                },
                sources: self::SOURCES,
            ),
        ];
    }

    private static function article(HelpArticle $article): Page
    {
        return new Page(
            KnowledgeBaseController::ARTICLE,
            t('support.help.page', ['title' => $article->getTitle()]),
            sources: self::SOURCES,
            parameters: ['category' => $article->getCategory()->getSlug(), 'article' => $article->getSlug()],
        );
    }
}
