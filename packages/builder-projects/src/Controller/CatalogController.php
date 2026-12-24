<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Controller;

use AdzerCMS\BuilderProjects\Repository\ProjectVersionRepository;
use AdzerCMS\Core\Seo\Breadcrumbs;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Table;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final class CatalogController extends AbstractController
{
    public const CATALOG = 'builder_catalog';

    public function __construct(
        private readonly ProjectVersionRepository $versions,
        private readonly Breadcrumbs $breadcrumbs,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/templates', name: self::CATALOG, methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::CATALOG, [], '', t('builderprojects.catalog.empty'));

        return $this->render('@BuilderProjects/catalog.html.twig', [
            'table' => $table,
            'rows' => $this->versions->catalog($table),
            'trail' => $this->breadcrumbs->trail([['name' => $this->translator->trans('builderprojects.catalog.title'), 'url' => $this->generateUrl(self::CATALOG, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)]]),
        ]);
    }
}
