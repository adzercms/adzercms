<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Attachment\Attachments;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Entity\TicketAttachment;
use AdzerCMS\Support\Entity\TicketMessage;
use AdzerCMS\Support\Help\Help;
use AdzerCMS\Support\Repository\TicketAttachmentRepository;
use AdzerCMS\Support\Repository\TicketMessageRepository;
use AdzerCMS\Support\Repository\TicketRepository;
use AdzerCMS\Support\Subjects;
use AdzerCMS\Support\SupportSettings;
use AdzerCMS\Support\TicketKinds;
use AdzerCMS\Support\Tickets;
use AdzerCMS\Support\TicketStatus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/support')]
#[IsGranted(Role::USER)]
final class SupportController extends AbstractController
{
    private const EDIT = 'edit';
    private const REDACT = 'redact';
    private const DRAFT = 'support_reply_';

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly TicketMessageRepository $messages,
        private readonly TicketAttachmentRepository $attachments,
        private readonly Attachments $files,
        private readonly Subjects $subjects,
        private readonly TicketKinds $kinds,
        private readonly SupportSettings $support,
        private readonly Tickets $service,
        private readonly Help $help,
        private readonly GuardedSave $saves,
        private readonly PublicForm $form,
    ) {
    }

    #[Route('', name: 'support_tickets', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $staff = $this->staff($user);
        $owner = $this->owner($user);
        $archive = 'archive' === $request->query->get('tab');

        $departments = $this->tickets->departments($owner);
        $kinds = $staff ? $this->kinds->all() : [];

        $table = Table::of($request, 'support_tickets', array_values(array_filter([
            Column::of('number', t('support.column.number'), 't.id')->aside(),
            $staff ? Column::of('user', t('support.column.user'), 's.id') : null,
            Column::of('subject', t('support.column.subject'), 't.subject'),
            Column::of('department', t('support.column.department'), 't.department')->aside(),
            Column::of('at', t('support.column.at'), 't.lastMessageAt')->aside(),
            Column::of('status', t('core.column.status'), 't.status'),
        ])), 'at', false,
            filters: array_values(array_filter([
                Filter::select('department', t('support.column.department'), array_combine($departments, $departments))->on('t.department'),
                [] === $kinds ? null : Filter::cases('kind', t('support.column.kind'), $kinds)->on('t.kind'),
                $archive ? null : Filter::cases('status', t('core.column.status'), TicketStatus::active())->on('t.status'),
            ])),
            sticky: $archive ? ['tab' => 'archive'] : [],
            creation: [['href' => $this->generateUrl('support_ticket_new'), 'label' => t('support.ticket.new')]],
        );

        $context = [
            'staff' => $staff,
            'archive' => $archive,
            'table' => $table,
            'rows' => $this->tickets->page($owner, $archive, $table),
            'counts' => $this->tickets->counts($owner),
        ];

        if ($request->headers->has('HX-Request')) {
            return $this->render('@Support/support/_tickets.html.twig', $context);
        }

        return $this->render('@Support/support/tickets.html.twig', $context);
    }

    #[Route('/new', name: 'support_ticket_new', methods: ['GET', 'POST'])]
    public function create(#[CurrentUser] User $user, Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $outcome = $this->subjects->check($user, $request) ?? $this->form->written(self::class, $user) ?? $this->service->open(
                $user,
                $request->request->getString('subject'),
                $request->request->getString('department'),
                $request->request->getString('body'),
                $request->files->all('files'),
            );

            if ($outcome instanceof Ticket) {
                $this->subjects->attach($outcome, $request);
                $this->addFlash('success', t('support.flash.opened', ['number' => $outcome->getId()]));

                return $this->redirectToRoute('support_ticket', ['id' => $outcome->getId()]);
            }

            $this->addFlash('error', $outcome->reason);
        }

        return $this->render('@Support/support/new.html.twig', [
            'departments' => $this->support->departments(),
            'subjects' => $this->subjects->fields($user, $request),
            'allowance' => $this->support->attachments(),
            'department' => (string) $request->request->get('department'),
            'subject' => $request->request->getString('subject', $request->query->getString('subject')),
            'body' => (string) $request->request->get('body'),
        ]);
    }

    #[Route('/{id}', name: 'support_ticket', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $ticket = $this->found($this->tickets->conversation($id, $this->owner($user)));
        $staff = $this->staff($user);
        $draft = $request->getSession()->get(self::DRAFT.$id);

        return $this->render('@Support/support/ticket.html.twig', [
            'ticket' => $ticket,
            'subjects' => $this->subjects->links($ticket, $user),
            'staff' => $staff,
            'unread' => !$this->isGranted(AuthenticatedVoter::IS_IMPERSONATOR) && $this->service->unread($ticket, $staff),
            'support_label' => $ticket->getDepartment(),
            'allowance' => $this->support->attachments(),
            'links' => $staff && !$ticket->getStatus()->isClosed() && $this->help->enabled() ? $this->help->reply('', $ticket->getSubject()) : null,
            'draft' => \is_string($draft) ? $draft : '',
        ]);
    }

    #[Route('/{id}/read', name: 'support_ticket_read', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function read(#[CurrentUser] User $user, int $id): Response
    {
        $ticket = $this->found($this->tickets->conversation($id, $this->owner($user)));
        if (!$this->isGranted(AuthenticatedVoter::IS_IMPERSONATOR)) {
            $this->service->read($ticket, $this->staff($user));
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/reply', name: 'support_ticket_reply', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reply(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $ticket = $this->found($this->tickets->reachable($id, $this->owner($user)));
        $body = $request->request->getString('body');
        $refusal = $this->form->series(self::class, $user) ?? $this->service->reply(
            $ticket,
            $user,
            $this->staff($user),
            $body,
            $request->files->all('files'),
        );

        if (null === $refusal) {
            $request->getSession()->remove(self::DRAFT.$id);
            $this->addFlash('success', t('support.flash.sent'));
        } else {
            $request->getSession()->set(self::DRAFT.$id, $body);
            $this->addFlash('error', $refusal->reason);
        }

        return $this->redirectToRoute('support_ticket', ['id' => $id]);
    }

    #[Route('/{id}/close', name: 'support_ticket_close', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function close(#[CurrentUser] User $user, int $id): Response
    {
        $this->service->close($this->found($this->tickets->reachable($id, $this->owner($user))));
        $this->addFlash('success', t('support.flash.closed'));

        return $this->redirectToRoute('support_tickets');
    }

    #[Route('/{id}/reopen', name: 'support_ticket_reopen', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reopen(#[CurrentUser] User $user, int $id): Response
    {
        $this->service->reopen($this->any($user, $id));
        $this->addFlash('success', t('support.flash.reopened'));

        return $this->redirectToRoute('support_ticket', ['id' => $id]);
    }

    #[Route('/{id}/drop', name: 'support_ticket_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(#[CurrentUser] User $user, int $id): Response
    {
        $this->service->drop($this->any($user, $id));
        $this->addFlash('success', t('support.flash.ticket_dropped', ['number' => $id]));

        return $this->redirectToRoute('support_tickets');
    }

    #[Route('/message/{id}/drop', name: 'support_message_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dropMessage(#[CurrentUser] User $user, int $id): Response
    {
        $message = $this->message($user, $id);
        $ticket = $message->getTicket()->getId();
        $refusal = $this->service->remove($message);
        $this->addFlash(...null === $refusal ? ['success', t('support.flash.dropped')] : ['error', $refusal->reason]);

        return $this->redirectToRoute('support_ticket', ['id' => $ticket]);
    }

    #[Route('/message/{id}/{action}', name: 'support_message', requirements: ['id' => '\d+', 'action' => self::EDIT.'|'.self::REDACT], methods: ['GET', 'POST'])]
    public function editMessage(#[CurrentUser] User $user, Request $request, int $id, string $action): Response
    {
        $message = $this->message($user, $id);
        $page = ['id' => (int) $message->getTicket()->getId()];
        $input = $request->request;
        $refusal = null;
        if ($request->isMethod('POST')) {
            $body = $input->getString('body');
            $dropped = array_values(array_map(intval(...), $input->all('dropped')));
            $refusal = $this->saves->record($message, static fn (): Stored => Tickets::stored($message), fn (): ?Refusal => self::REDACT === $action
                ? $this->service->redact($message, $body, $dropped)
                : $this->service->edit($message, $body, $request->files->all('files'), $dropped), 'support_ticket', $page);
            if (null === $refusal) {
                $this->addFlash('success', self::REDACT === $action ? t('support.flash.redacted') : t('support.flash.edited'));

                return Fragment::go($this->generateUrl('support_ticket', $page));
            }
        }

        return $this->render('@Support/support/_message.html.twig', [
            'message' => $message,
            'action' => $action,
            'stored' => Tickets::stored($message),
            'input' => $input->all(),
            'allowance' => $this->support->attachments(),
            'error' => $refusal,
        ]);
    }

    #[Route('/attachment/{id}', name: 'support_attachment', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function attachment(#[CurrentUser] User $user, int $id): Response
    {
        $attachment = $this->attachments->find($id);
        if (!$attachment instanceof TicketAttachment) {
            throw $this->createNotFoundException();
        }

        $this->found($this->tickets->reachable(
            (int) $attachment->getMessage()->getTicket()->getId(),
            $this->owner($user),
        ));

        return $this->files->response($attachment);
    }

    private function message(User $user, int $id): TicketMessage
    {
        if (!$this->staff($user)) {
            throw $this->createAccessDeniedException();
        }

        return $this->messages->find($id) ?? throw $this->createNotFoundException();
    }

    private function any(User $user, int $id): Ticket
    {
        if (!$this->staff($user)) {
            throw $this->createAccessDeniedException();
        }

        return $this->found($this->tickets->conversation($id, null));
    }

    private function found(?Ticket $ticket): Ticket
    {
        if (null === $ticket) {
            throw $this->createNotFoundException();
        }

        return $ticket;
    }

    private function owner(User $user): ?User
    {
        return $this->staff($user) ? null : $user;
    }

    private function staff(User $user): bool
    {
        return Role::Admin === $user->getRole();
    }
}
