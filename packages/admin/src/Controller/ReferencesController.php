<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\PageTabs;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/references')]
#[IsGranted(Role::ADMIN)]
final class ReferencesController extends AbstractController
{
    #[Route('', name: 'admin_references', methods: ['GET'])]
    public function references(Request $request, PageTabs $pages): Response
    {
        $opened = $pages->opened(Tabs::ADMIN_REFERENCES, null, $request) ?? throw $this->createNotFoundException();

        return $request->headers->has('HX-Request')
            ? $this->render($opened['fragment']['template'], $opened['fragment']['context'])
            : $this->render('@Admin/admin/references.html.twig', $opened);
    }
}
