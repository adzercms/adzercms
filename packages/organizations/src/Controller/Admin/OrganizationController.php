<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Controller\Admin;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Organizations\OrganizationRows;
use AdzerCMS\Organizations\Organizations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted(Role::ADMIN)]
final class OrganizationController extends AbstractController
{
    public function __construct(private readonly OrganizationRows $rows)
    {
    }

    #[Route('/organizations', name: 'admin_organizations', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->render($request->headers->has('HX-Request') ? '@Organizations/admin/_sections.html.twig' : '@Organizations/admin/organizations.html.twig', [
            'own' => $this->rows->listing($request, 'admin_organizations', Organizations::OPERATOR) + ['actions' => [Organizations::adding(Organizations::OPERATOR)]],
            'everyone' => $this->rows->listing($request, 'admin_organizations', OrganizationRows::EVERYONE),
        ]);
    }
}
