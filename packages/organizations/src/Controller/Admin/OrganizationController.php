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
        return $this->render('@Organizations/admin/organizations.html.twig', $this->rows->listing($request, 'admin_organizations', OrganizationRows::EVERYONE));
    }

    #[Route('/organizations/operator', name: 'admin_organizations_operator', methods: ['GET'])]
    public function operator(Request $request): Response
    {
        return $this->render('@Organizations/admin/operator.html.twig', $this->rows->listing($request, 'admin_organizations_operator', Organizations::OPERATOR) + [
            'actions' => [Organizations::adding(Organizations::OPERATOR)],
        ]);
    }
}
