<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Controller;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Inbox;
use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Table;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/notices')]
#[IsGranted(Role::USER)]
final class NoticeController extends AbstractController
{
    public const LIST = 'cabinet_notices';
    private const TAB = 'tab';
    private const ALL = 'all';
    private const LATEST = 10;

    public function __construct(private readonly CabinetNoticeRepository $notices, private readonly Inbox $inbox)
    {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $context = $this->listing($user, $request);

        return $request->headers->has('HX-Request')
            ? $this->render('@Cabinet/cabinet/_notices.html.twig', $context)
            : $this->render('@Cabinet/cabinet/notices.html.twig', $context);
    }

    // ACMS-UI-0303
    #[Route('/latest', name: 'cabinet_notices_latest', methods: ['GET'])]
    public function latest(#[CurrentUser] User $user): Response
    {
        return $this->render('@Cabinet/cabinet/_latest.html.twig', [
            'notices' => $this->notices->latest($user, self::LATEST),
            'unread' => $this->owned() ? $this->inbox->unread($user) : 0,
            'all' => $this->everything(),
        ]);
    }

    #[Route('/{id}', name: 'cabinet_notices_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $notice = $this->found($user, $id);

        return $this->render('@Cabinet/cabinet/_notice.html.twig', ['notice' => $notice, 'unread' => null === $notice->getReadAt() && $this->owned()]);
    }

    #[Route('/{id}/read', name: 'cabinet_notices_read', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function read(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $notice = $this->found($user, $id);
        if ($this->owned()) {
            $this->inbox->read($notice);
        }

        return $this->render('@Cabinet/cabinet/notices.html.twig', $this->listing($user, $request));
    }

    #[Route('/read', name: 'cabinet_notices_read_all', methods: ['POST'])]
    public function readAll(#[CurrentUser] User $user, Request $request): Response
    {
        if ($this->owned()) {
            $this->inbox->readAll($user);
        }

        return $this->redirect(Back::of($request, $this->everything()));
    }

    private function everything(): string
    {
        return $this->generateUrl(self::LIST, [self::TAB => self::ALL]);
    }

    /** @return array{table: Table, rows: list<CabinetNotice>, all: bool, counts: array{unread: int, all: int}} */
    private function listing(User $user, Request $request): array
    {
        $all = self::ALL === $request->query->get(self::TAB);
        $table = Table::of($request, self::LIST, [
            Column::of('title', t('cabinet.notice.title'), 'n.title'),
            Column::of('at', t('cabinet.notice.at'), 'n.createdAt'),
        ], 'at', false, sticky: $all ? [self::TAB => self::ALL] : []);

        return [
            'table' => $table,
            'rows' => $this->notices->page($user, !$all, $table),
            'all' => $all,
            'counts' => ['unread' => $this->inbox->unread($user), 'all' => $this->notices->count(['user' => $user])],
        ];
    }

    private function found(User $user, int $id): CabinetNotice
    {
        return $this->notices->findOneBy(['id' => $id, 'user' => $user]) ?? throw $this->createNotFoundException();
    }

    private function owned(): bool
    {
        return !$this->isGranted(AuthenticatedVoter::IS_IMPERSONATOR);
    }
}
