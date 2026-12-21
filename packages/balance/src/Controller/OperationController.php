<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Controller;

use AdzerCMS\Balance\Operations;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::USER)]
final class OperationController extends AbstractController
{
    #[Route('/operation/{source}/{id}', name: 'balance_operation', requirements: ['source' => Operations::ENTRY.'|'.Operations::ORDER, 'id' => '\d+'], methods: ['GET'])]
    public function operation(#[CurrentUser] User $user, string $source, int $id, Operations $operations): Response
    {
        $operator = $this->isGranted(Role::ADMIN);

        return $this->render('@Balance/_operation.html.twig', [
            'operation' => $operations->find($operator ? null : $user, $source, $id) ?? throw $this->createNotFoundException(),
            'operator' => $operator,
        ]);
    }
}
