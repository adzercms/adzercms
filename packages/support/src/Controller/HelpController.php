<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Support\Help\Help;
use AdzerCMS\Support\Help\HelpAnswer;
use AdzerCMS\Support\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/support/help')]
#[IsGranted(Role::USER)]
final class HelpController extends AbstractController
{
    public const WINDOW = 'support_help_window';

    public function __construct(
        private readonly Help $help,
        private readonly TicketRepository $tickets,
    ) {
    }

    #[Route('/window', name: self::WINDOW, methods: ['GET'])]
    public function dialog(Request $request): Response
    {
        return $this->render('@Support/support/_help_window.html.twig', ['answer' => $this->answer($request)]);
    }

    #[Route('', name: 'support_help', methods: ['GET'])]
    public function window(Request $request): Response
    {
        return $this->render('@Support/support/_help.html.twig', ['answer' => $this->answer($request)]);
    }

    #[Route('/ticket/{id}', name: 'support_help_ticket', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function ticket(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $this->open();

        if (Role::Admin !== $user->getRole()) {
            throw $this->createAccessDeniedException();
        }

        $ticket = $this->tickets->find($id) ?? throw $this->createNotFoundException();

        return $this->render('@Support/support/_help_ticket.html.twig', [
            'links' => $this->help->reply((string) $request->query->get('q'), $ticket->getSubject()),
        ]);
    }

    private function answer(Request $request): HelpAnswer
    {
        $this->open();

        return $this->help->window((string) $request->query->get('q'), (string) parse_url(Back::here($request), \PHP_URL_PATH));
    }

    private function open(): void
    {
        if (!$this->help->enabled()) {
            throw $this->createNotFoundException();
        }
    }
}
