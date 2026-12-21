<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Controller\Admin;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Organizations\OrganizationRows;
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
        $context = $this->rows->listing($request, 'admin_organizations', OrganizationRows::EVERYONE);

        if ($request->headers->has('HX-Request')) {
            return $this->render(OrganizationRows::TEMPLATE, $context);
        }

        return $this->render('@Organizations/admin/organizations.html.twig', $context);
    }
}
