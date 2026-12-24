<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Controller;

use AdzerCMS\Contracts\Module\Category;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Core\Http\ImmutableFileResponse;
use AdzerCMS\Core\Seo\Breadcrumbs;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Text\Document;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Extensions\Entity\Extension;
use AdzerCMS\Extensions\ExtensionImages;
use AdzerCMS\Extensions\ExtensionPrice;
use AdzerCMS\Extensions\Repository\ExtensionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/** @phpstan-import-type Link from Breadcrumbs */
final class CatalogController extends AbstractController
{
    public const PAGE = 'extensions';
    public const GUIDE = 'extensions_publishing';
    public const IMAGE = 'extensions_image';

    private const string GUIDE_PAGE = __DIR__.'/../../docs/publishing';

    public function __construct(
        private readonly ExtensionRepository $extensions,
        private readonly ExtensionImages $images,
        private readonly Breadcrumbs $breadcrumbs,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/extensions', name: self::PAGE, methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE, Language::VISITOR => true])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::PAGE, [], '', t('extensions.empty'), filters: [
            Filter::tabs('type', ExtensionType::all(), ExtensionType::tabs())->on('e.type'),
            Filter::cases('category', t('extensions.filter.category'), Category::cases()),
            Filter::cases('price', t('extensions.filter.price'), ExtensionPrice::cases())->filled('e.price', ExtensionPrice::Paid),
        ]);
        $context = ['table' => $table, 'rows' => $this->extensions->published($table)];

        if ($request->headers->has('HX-Request')) {
            return $this->render('@Extensions/_catalog.html.twig', $context);
        }

        return $this->render('@Extensions/catalog.html.twig', $context + ['trail' => $this->trail()]);
    }

    #[Route('/extensions/publishing', name: self::GUIDE, methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE, Language::VISITOR => true])]
    public function guide(Request $request): Response
    {
        $guide = Document::read(self::GUIDE_PAGE, $request->getLocale()) ?? throw $this->createNotFoundException();

        return $this->render('@Extensions/guide.html.twig', [
            'guide' => $guide,
            'trail' => $this->trail(['name' => $guide->title, 'url' => $this->generateUrl(self::GUIDE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)]),
        ]);
    }

    #[Route('/extensions/images/{file}', name: self::IMAGE, requirements: ['file' => '[^/]+'], methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SHARED])]
    public function image(string $file, Request $request): Response
    {
        return new ImmutableFileResponse($this->images->path($file) ?? throw $this->createNotFoundException(), $request);
    }

    #[Route('/extensions/store.json', name: 'extensions_store', methods: ['GET'], defaults: [Hosts::ROLE => Hosts::SITE])]
    public function store(Request $request): Response
    {
        $response = new JsonResponse(['extensions' => array_map(fn (Extension $extension): array => [
            'name' => $extension->getName(),
            'type' => $extension->getType()->value,
            'demo' => $extension->getDemo(),
            'images' => array_map(fn (string $name): string => $this->generateUrl(self::IMAGE, ['file' => $name], UrlGeneratorInterface::ABSOLUTE_URL), $extension->getImages()),
        ], $this->extensions->listed())]);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * @param Link ...$under
     *
     * @return non-empty-list<Link>
     */
    private function trail(array ...$under): array
    {
        return $this->breadcrumbs->trail([
            ['name' => $this->translator->trans('extensions.catalog.title'), 'url' => $this->generateUrl(self::PAGE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)],
            ...array_values($under),
        ]);
    }
}
