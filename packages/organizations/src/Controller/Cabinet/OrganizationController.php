<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Controller\Cabinet;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Intent;
use AdzerCMS\Organizations\OrganizationRows;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::USER)]
final class OrganizationController extends AbstractController
{
    #[Route('/organizations', name: 'cabinet_organizations', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request, OrganizationRows $rows, OrganizationRepository $organizations, Intent $intent): Response
    {
        if ([] === $organizations->ofOperator(true)) {
            throw $this->createNotFoundException();
        }
        $intent->keep($request->query->getString(Back::FIELD));

        return $this->render('@Organizations/cabinet/organizations.html.twig', $rows->listing(
            $request,
            'cabinet_organizations',
            Organizations::MINE,
            $user,
        ) + ['actions' => [Organizations::adding(Organizations::MINE)]]);
    }
}
