<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Help;

use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Support\Controller\Admin\KnowledgeController;
use AdzerCMS\Support\Controller\KnowledgeBaseController;
use AdzerCMS\Support\Repository\HelpArticleRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class OpenedArticle implements PageEditor
{
    public function __construct(private HelpArticleRepository $articles, private UrlGeneratorInterface $urls)
    {
    }

    public function address(string $route, array $parameters): ?string
    {
        $article = KnowledgeBaseController::ARTICLE === $route ? $this->articles->published($parameters['category'], $parameters['article']) : null;

        return null === $article ? null : $this->urls->generate(KnowledgeController::ARTICLE, ['id' => $article->getId()]);
    }
}
