<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Controller;

use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Http\ImmutableFileResponse;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Seo\Unindexed;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Repository\PageRepository;
use AdzerCMS\Pages\Site;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PageController extends AbstractController
{
    public const ROOT = 'pages_root';
    public const PAGE = 'pages_page';
    public const PREVIEW = 'admin_page_preview';
    public const PICTURE = 'pages_picture';
    public const CARD = 'pages_card';
    public const LAST = \PHP_INT_MIN;
    private const AGE = 31536000;

    public function __construct(
        private readonly PageRepository $pages,
        private readonly Site $site,
        private readonly Pictures $pictures,
        private readonly Zones $zones,
    ) {
    }

    #[Route('/', name: self::ROOT, methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE], priority: -1)]
    public function root(Entries $entries, Request $request): Response
    {
        $page = $this->pages->published(Page::ROOT, $this->zones->current());
        if (null !== $page) {
            return $this->show($page, $request);
        }

        return $this->moved(Page::ROOT) ?? $this->redirect($entries->url(CabinetEntry::Home) ?? throw $this->createNotFoundException());
    }

    #[Route('/{path}', name: self::PAGE, requirements: ['path' => Page::FORMER], methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE], options: ['utf8' => true, 'fallback' => true], priority: self::LAST)]
    public function page(string $path, Request $request): Response
    {
        $page = $this->pages->published('/'.$path, $this->zones->current());
        if (null !== $page) {
            return $this->show($page, $request);
        }

        return $this->moved('/'.mb_strtolower($path)) ?? throw $this->createNotFoundException();
    }

    #[Route('/pages/pictures/{file}', name: self::PICTURE, requirements: ['file' => '[^/]+'], methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SHARED])]
    public function picture(string $file, Request $request): Response
    {
        return new ImmutableFileResponse($this->pictures->path($file) ?? throw $this->createNotFoundException(), $request);
    }

    #[Route('/pages/cards/{name}.jpg', name: self::CARD, requirements: ['name' => '[0-9a-f]+'], methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SHARED])]
    public function card(string $name): Response
    {
        $card = $this->pictures->card($name.Photos::EXTENSION) ?? throw $this->createNotFoundException();

        return new Response($card, headers: ['Content-Type' => 'image/jpeg'])->setPublic()->setMaxAge(self::AGE)->setImmutable();
    }

    #[Route('/admin/pages/{id}/preview', name: self::PREVIEW, requirements: ['id' => '\d+'], methods: ['GET'], defaults: [Unindexed::ROUTE => true])]
    #[IsGranted(Role::ADMIN)]
    public function preview(Page $page, Language $language, Request $request): Response
    {
        return $language->within($page->getZone(), fn (): Response => $this->show($page, $request));
    }

    private function show(Page $page, Request $request): Response
    {
        if ($page->isUnindexed()) {
            $request->attributes->set(Unindexed::ROUTE, true);
        }

        return $this->render('@Pages/page.html.twig', ['page' => $page, 'view' => $this->site->view($page)]);
    }

    private function moved(string $path): ?Response
    {
        $page = $this->pages->moved($path, $this->zones->current());

        return null === $page ? null : $this->redirect($this->site->url($page), Response::HTTP_MOVED_PERMANENTLY);
    }
}
