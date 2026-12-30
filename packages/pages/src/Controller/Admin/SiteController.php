<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Controller\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Badge;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\ZoneTabs;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Pages\BlockRows;
use AdzerCMS\Pages\Controller\PageController;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\PageForm;
use AdzerCMS\Pages\Repository\PageRepository;
use AdzerCMS\Pages\Site;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\StaticMessage;

use function Symfony\Component\Translation\t;

#[Route('/admin/pages')]
#[IsGranted(Role::ADMIN)]
final class SiteController extends AbstractController
{
    public const LIST = 'admin_pages';
    public const PAGE = 'admin_page';
    public const ACTIONS = 'pages.page.actions';
    public const TOOLS = 'pages.list.actions';

    private const ORDER = 'admin_pages_order';
    private const ROWS = '@Pages/admin/_pages.html.twig';

    public function __construct(
        private readonly PageRepository $pages,
        private readonly PageForm $form,
        private readonly BlockRows $blocks,
        private readonly Site $site,
        private readonly PageMap $map,
        private readonly Hosts $hosts,
        private readonly ZoneTabs $zones,
    ) {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->render($request->headers->has('HX-Request') ? self::ROWS : '@Pages/admin/pages.html.twig', $this->listing($request));
    }

    #[Route('/order', name: self::ORDER, methods: ['POST'])]
    public function order(Request $request): Response
    {
        $this->form->arrange(Order::moved($request), $this->zones->chosen());

        return $this->render(self::ROWS, $this->listing($request));
    }

    #[Route('/new', name: 'admin_page_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $zone = $this->zones->chosen();
        $refusals = [];
        if ($request->isMethod('POST')) {
            $outcome = $this->form->add($request->request, $zone);
            if ($outcome instanceof Page) {
                $this->addFlash('success', t('pages.flash.added', ['title' => $this->site->title($outcome)]));

                return Fragment::go($this->generateUrl(self::PAGE, ['id' => $outcome->getId()]));
            }
            $refusals = $outcome;
        }
        $originals = $this->form->originals($zone);
        $original = $originals[(int) $request->query->getString(PageForm::SOURCE)] ?? null;

        return $this->render('@Pages/admin/_new.html.twig', [
            'originals' => array_map($this->site->title(...), $originals),
            'input' => $request->request->all() + (null === $original ? [] : [PageForm::SOURCE => $original->getId(), PageForm::TITLE => $original->getTitle(), PageForm::PATH => $original->getPath()]),
            'refusals' => $refusals,
        ]);
    }

    #[Route('/{id}', name: self::PAGE, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Page $page, Request $request): Response
    {
        return $this->card($page, $request, [], null);
    }

    #[Route('/{id}', name: 'admin_page_save', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function save(Page $page, Request $request): Response
    {
        $card = $request->files->get(PageForm::CARD);
        $refusals = $this->form->save($page, $request->request, $card instanceof UploadedFile ? $card : null);
        if ([] !== $refusals) {
            return $this->card($page, $request, $refusals, $request->request->all());
        }
        $this->addFlash('success', t('pages.flash.saved', ['title' => $this->site->title($page)]));

        return $this->redirectToRoute(self::PAGE, ['id' => $page->getId()]);
    }

    #[Route('/{id}/drop', name: 'admin_page_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(Page $page): Response
    {
        $title = $this->site->title($page);
        $this->form->drop($page);
        $this->addFlash('success', t('pages.flash.dropped', ['title' => $title]));

        return $this->redirectToRoute(self::LIST, $this->zones->query($page->getZone()));
    }

    /** @return array<string, mixed> */
    private function listing(Request $request): array
    {
        $zone = $this->zones->chosen();
        $table = Table::of($request, self::LIST, [
            Column::live(PageForm::TITLE, t('pages.field.title'), static fn (array $row): string => $row['title']),
            Column::live(PageForm::PATH, t('pages.field.path'), static fn (array $row): string => $row['path']),
            Column::live(PageForm::PUBLISHED, t('pages.field.published'), static fn (array $row): bool => $row['published']),
        ], PageForm::TITLE, sticky: [ZoneTabs::PARAMETER => $zone], order: Order::of(self::ORDER), live: true, creation: [['route' => 'admin_page_new', 'params' => [ZoneTabs::PARAMETER => $zone], 'label' => t('pages.add')]]);

        $home = $this->map->home();
        $rows = array_map(fn (Page $page): array => [
            'id' => $page->getId(),
            'title' => $this->site->title($page),
            'path' => $page->getPath(),
            'published' => $page->isPublished(),
            'replaced' => null === $home || Page::ROOT !== $page->getPath() ? null : Badge::idle(t('pages.page.replaced', ['page' => $home->label])),
        ], $this->pages->ordered($zone));

        return ['table' => $table, 'rows' => $table->rows($rows)];
    }

    /**
     * @param array<string, Refusal>    $refusals
     * @param array<string, mixed>|null $input
     */
    private function card(Page $page, Request $request, array $refusals, ?array $input): Response
    {
        return $this->render('@Pages/admin/page.html.twig', [
            'page' => $page,
            'title' => $this->site->title($page),
            'zone' => null === $page->getZone() ? null : Badge::idle(new StaticMessage($this->hosts->name($page->getZone()))),
            'open' => $page->isPublished() ? $this->site->url($page) : $this->generateUrl(PageController::PREVIEW, ['id' => $page->getId()]),
            'refusals' => $refusals,
            'stored' => $this->form->stored($page),
            'input' => $input ?? $this->form->settings($page),
            'blocks' => $this->blocks->listing($page, $request),
        ], new Response(status: [] === $refusals ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
