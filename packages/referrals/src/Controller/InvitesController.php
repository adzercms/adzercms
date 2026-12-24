<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Referrals\Invites;
use AdzerCMS\Referrals\Program;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[IsGranted(Role::USER)]
final class InvitesController extends AbstractController
{
    public const string PAGE = 'referrals_invites';

    #[Route('/cabinet/invites', name: self::PAGE, methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request, Program $program, Invites $invites): Response
    {
        if (!$program->open()) {
            throw $this->createNotFoundException();
        }

        $table = Table::of($request, self::PAGE, [
            Column::of('name', t('referrals.column.name'), 'u.firstName', 'u.id'),
            Column::of('since', t('referrals.column.since'), 'u.createdAt', 'u.id'),
            Column::plain('brought'),
        ], 'since', t('referrals.empty'), ascending: false);
        $rows = $invites->page($user, $table);

        return $this->render($request->headers->has('HX-Request') ? '@Referrals/cabinet/_invited.html.twig' : '@Referrals/cabinet/invites.html.twig', [
            'link' => $invites->link($user),
            'table' => $table,
            'rows' => $rows,
        ] + $program->of($user, $rows));
    }
}
