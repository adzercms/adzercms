<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Pages\PageForm;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use AdzerCMS\Pages\Site;
use Symfony\Component\HttpFoundation\Request;

final readonly class SiteDocuments implements DocumentSource
{
    public function __construct(
        private PageRepository $pages,
        private PageBlockRepository $blocks,
        private SavedBlockRepository $saved,
        private Pictures $pictures,
        private Site $site,
        private PageForm $form,
        private Language $language,
    ) {
    }

    public function document(Request $request): ?SiteDocument
    {
        $page = $this->pages->find($request->attributes->getInt('id'));

        return null === $page ? null : new SiteDocument($page, $this->blocks, $this->saved, $this->pictures, $this->site, $this->form, $this->language);
    }
}
