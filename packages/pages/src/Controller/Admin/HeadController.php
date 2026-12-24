<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Controller\Admin;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Pages\Heads;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin/pages/seo')]
#[IsGranted(Role::ADMIN)]
final class HeadController extends AbstractController
{
    public const LIST = 'admin_pages_seo';

    public function __construct(private readonly Heads $heads)
    {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::live('page', t('pages.seo.page'), static fn (array $row): TranslatableInterface => $row['page']->label),
            Column::live('path', t('pages.field.path'), static fn (array $row): string => $row['path']),
            Column::live(Heads::TITLE, t('pages.field.title'), static fn (array $row): ?string => $row['head']?->getTitle()),
            Column::live(Heads::DESCRIPTION, t('pages.field.description'), static fn (array $row): ?string => $row['head']?->getDescription())->aside(),
            Column::plain('actions'),
        ], 'path', t('pages.seo.empty'), live: true);

        return $this->render(
            $request->headers->has('HX-Request') ? '@Pages/admin/_heads.html.twig' : '@Pages/admin/heads.html.twig',
            ['table' => $table, 'rows' => $table->rows($this->heads->rows())],
        );
    }

    #[Route('/{route}', name: 'admin_pages_head', methods: ['GET', 'POST'])]
    public function edit(string $route, Request $request): Response
    {
        $page = $this->heads->find($route, $request->query->all('of')) ?? throw $this->createNotFoundException();
        $head = $this->heads->record($page);
        $input = [Heads::TITLE => $head?->getTitle(), Heads::DESCRIPTION => $head?->getDescription()];
        $refusals = [];
        if ($request->isMethod('POST')) {
            $input = [Heads::TITLE => $request->request->getString(Heads::TITLE), Heads::DESCRIPTION => $request->request->getString(Heads::DESCRIPTION)];
            $refusals = $this->heads->save($page, $input[Heads::TITLE], $input[Heads::DESCRIPTION]);
            if ([] === $refusals) {
                $this->addFlash('success', t('pages.seo.saved'));

                return Fragment::go(Back::of($request, $this->generateUrl(self::LIST)));
            }
        }

        return $this->render('@Pages/admin/_head.html.twig', ['page' => $page, 'stored' => $this->heads->stored($page), 'input' => $input, 'refusals' => $refusals]);
    }
}
