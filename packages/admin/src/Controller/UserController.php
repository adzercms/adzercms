<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Contracts\Account\Newcomer;
use AdzerCMS\Contracts\Account\UserCreation;
use AdzerCMS\Contracts\Account\UserPlaces;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Account\Contacts;
use AdzerCMS\Core\Account\Password;
use AdzerCMS\Core\Account\RestrictionTerm;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Roles;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Account\UserRemoval;
use AdzerCMS\Core\Account\UserRows;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Secret;
use AdzerCMS\Core\Notice\Status as NoticeStatus;
use AdzerCMS\Core\Repository\ConsentRepository;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\PageTabs;
use AdzerCMS\Core\Ui\Stored;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/users')]
#[IsGranted(Role::ADMIN)]
final class UserController extends AbstractController
{
    private const RECORD = 'admin_user';
    private const PROFILE = 'profile';
    private const NOTES = 'notes';

    private readonly ?UserPlaces $places;

    /**
     * @param iterable<UserPlaces>   $places
     * @param iterable<UserCreation> $creations
     */
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserRows $rows,
        private readonly Contacts $contacts,
        private readonly UserRemoval $removal,
        private readonly PageTabs $pages,
        private readonly Roles $roles,
        private readonly EntityManagerInterface $em,
        private readonly GuardedSave $saves,
        private readonly ConsentRepository $consents,
        #[AutowireIterator(UserPlaces::class)]
        iterable $places,
        #[AutowireIterator(UserCreation::class)]
        private readonly iterable $creations,
    ) {
        $this->places = [...$places][0] ?? null;
    }

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $archive = 'archive' === $request->query->get('tab');
        $context = $this->rows->listing($request, 'admin_users', $archive, $archive ? ['tab' => 'archive'] : []);

        if ($request->headers->has('HX-Request')) {
            return $this->render(UserRows::TEMPLATE, $context);
        }

        return $this->render('@Admin/admin/users.html.twig', $context + [
            'counts' => $this->users->counts(),
            'creation' => $this->here() || [] !== ($this->places?->places() ?? []),
        ]);
    }

    #[Route('/new', name: 'admin_user_new', methods: ['GET', 'POST'])]
    public function create(Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $here = $this->here();
        $places = $this->places?->places() ?? [];
        if (!$here && [] === $places) {
            throw $this->createNotFoundException();
        }

        $user = new User();
        $error = null;
        $place = $request->request->getString('place');

        if ($request->isMethod('POST') && ('' !== $place || !$here)) {
            $error = isset($places[$place]) ? $this->place($place, $request) : new Refusal(t('admin.user.place'));

            if (null === $error) {
                $this->addFlash('success', t('admin.user.placed', ['place' => $places[$place]]));

                return Fragment::go($this->generateUrl('admin_users'));
            }
        } elseif ($request->isMethod('POST')) {
            $error = $this->fill($user, $request, $hasher);

            if (null === $error) {
                $user->setNote($request->request->getString('note'));
                $this->em->flush();
                $this->addFlash('success', t('admin.user.created', ['id' => $user->getId()]));

                return Fragment::go($this->generateUrl(self::RECORD, ['id' => $user->getId()]));
            }
        }

        return $this->render('@Admin/admin/_user_new.html.twig', [
            'user' => $user,
            'input' => $request->request->all(),
            'error' => $error,
            'here' => $here,
            'places' => $places,
            'place' => $place,
            'place_label' => $this->places?->label(),
            'roles' => $this->roles->chosen(),
        ]);
    }

    #[Route('/{id}', name: self::RECORD, requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(User $user, #[CurrentUser] User $operator, Request $request, UserPasswordHasherInterface $hasher): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->card($user, $operator, $request, $request->query->getString('tab'));
        }

        $id = (int) $user->getId();
        $refusal = $this->saves->record($user, static fn (): Stored => self::profile($user), fn (): ?Refusal => $this->fill($user, $request, $hasher), self::RECORD, ['id' => $id]);
        if (null !== $refusal) {
            return $this->card($user, $operator, $request, self::PROFILE, $refusal);
        }
        $this->addFlash('success', t('admin.user.saved'));

        return $this->redirectToRoute(self::RECORD, ['id' => $id]);
    }

    private function card(User $user, User $operator, Request $request, string $asked, ?Refusal $error = null): Response
    {
        $id = (int) $user->getId();
        $tabs = $this->pages->of(Tabs::ADMIN_USER, $id);
        $tab = \in_array($asked, [self::NOTES, ...array_keys($tabs)], true) ? $asked : self::PROFILE;
        $fragment = $this->pages->render($tabs, $tab, $id, $request, ['id' => $id, 'tab' => $tab]);

        if (null !== $fragment && $request->headers->has('HX-Request')) {
            return $this->render($fragment['template'], $fragment['context']);
        }

        return $this->render('@Admin/admin/user.html.twig', [
            'user' => $user,
            'tab' => $tab,
            'tabs' => $tabs,
            'stored' => self::NOTES === $tab ? self::notes($user) : self::profile($user),
            'input' => $request->request->all(),
            'error' => $error,
            'kept' => $user !== $operator && [] !== $this->removal->kept($user),
            'fragment' => $fragment,
            'roles' => $this->roles->chosen(),
            'advertising' => self::PROFILE === $tab ? $this->consents->latest(ConsentKind::Advertising, $user) : null,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private static function profile(User $user): Stored
    {
        return new Stored('user/'.$user->getId(), [
            $user->getComment(), $user->getLastName(), $user->getFirstName(), $user->getMiddleName(), $user->getPhone(), $user->getEmail(), $user->getStatus(), $user->getRole(),
        ]);
    }

    private static function notes(User $user): Stored
    {
        return new Stored('user_note/'.$user->getId(), [$user->getNote()]);
    }

    #[Route('/{id}/drop', name: 'admin_user_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(User $user, #[CurrentUser] User $operator): Response
    {
        $id = $user->getId();
        $refusal = $this->removal->refusal($user, $operator) ?? $this->removal->remove($user);

        if (null !== $refusal) {
            $this->addFlash('error', $refusal->reason);

            return $this->redirectToRoute(self::RECORD, ['id' => $id]);
        }

        $this->addFlash('success', t('admin.user.removed', ['id' => $id]));

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/{id}/state', name: 'admin_user_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function state(User $user, #[CurrentUser] User $operator, Request $request): Response
    {
        $status = $request->request->getEnum('status', Status::class) ?? throw $this->createNotFoundException();

        if ($user !== $operator && $status !== $user->getStatus()) {
            $this->removal->serve($user, $status);
            $this->addFlash('success', t(match ($status) {
                Status::Active => 'admin.user.served',
                Status::Stopped => 'admin.user.stopped',
                Status::Archived => 'admin.user.archived',
            }, ['id' => $user->getId()]));
        }

        return $this->back($request, $user);
    }

    #[Route('/{id}/restrict', name: 'admin_user_restrict', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function restrict(User $user, Request $request): Response
    {
        if (Role::User !== $user->getRole()) {
            throw $this->createNotFoundException();
        }
        if (!$request->isMethod('POST')) {
            return $this->render('@Admin/admin/_user_restrict.html.twig', ['user' => $user, 'terms' => RestrictionTerm::cases()]);
        }

        $user->restrict($request->request->getEnum('term', RestrictionTerm::class, RestrictionTerm::Hour));
        $this->em->flush();
        $this->addFlash('success', t('admin.user.restricted'));

        return Fragment::go(Back::of($request, $this->generateUrl(self::RECORD, ['id' => $user->getId()])));
    }

    #[Route('/{id}/unrestrict', name: 'admin_user_unrestrict', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function unrestrict(User $user, Request $request): Response
    {
        $user->unrestrict();
        $this->em->flush();
        $this->addFlash('success', t('admin.user.unrestricted'));

        return $this->back($request, $user);
    }

    private function back(Request $request, User $user): Response
    {
        return $this->redirect(Back::of($request, $this->generateUrl(self::RECORD, ['id' => $user->getId()])));
    }

    #[Route('/{id}/password', name: 'admin_user_password_form', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function passwordForm(User $user): Response
    {
        return $this->render('@Admin/admin/_user_password.html.twig', [
            'user' => $user,
            'password' => Password::issue(),
            'issued' => null,
        ]);
    }

    #[Route('/{id}/note', name: 'admin_user_note', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function note(User $user, #[CurrentUser] User $operator, Request $request): Response
    {
        $here = ['id' => (int) $user->getId(), 'tab' => self::NOTES];
        $refusal = $this->saves->record($user, static fn (): Stored => self::notes($user), static function () use ($user, $request): null {
            $user->setNote($request->request->getString('note'));

            return null;
        }, self::RECORD, $here);
        if (null !== $refusal) {
            return $this->card($user, $operator, $request, self::NOTES, $refusal);
        }
        $this->addFlash('success', t('admin.user.note_saved'));

        return $this->redirect(Back::of($request, $this->generateUrl(self::RECORD, $here)));
    }

    #[Route('/{id}/password', name: 'admin_user_password', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function password(User $user, Request $request, UserPasswordHasherInterface $hasher, Notifier $notifier): Response
    {
        $password = trim($request->request->getString('password'));
        $refusal = Password::refusal($password);

        if (null !== $refusal) {
            return $this->render('@Admin/admin/_user_password.html.twig', ['user' => $user, 'password' => $password, 'issued' => null, 'error' => $refusal->reason]);
        }

        $user->setPassword($hasher->hashPassword($user, $password));
        $this->em->flush();

        $notice = Toggle::On === Toggle::tryFrom($request->request->getString('mail'))
            ? $notifier->notifyMail($user, CoreEvent::PasswordIssued, ['password' => new Secret($password)])
            : null;

        return $this->render('@Admin/admin/_user_password.html.twig', [
            'user' => $user,
            'password' => $password,
            'issued' => $password,
            'mailed' => NoticeStatus::Sent === $notice?->getStatus(),
        ]);
    }

    private function here(): bool
    {
        foreach ($this->creations as $creation) {
            if (!$creation->here()) {
                return false;
            }
        }

        return true;
    }

    private function place(string $place, Request $request): ?Refusal
    {
        $input = $request->request;
        $contacts = $this->contacts($request, null);
        if ($contacts instanceof Refusal) {
            return $contacts;
        }
        $user = (new User())
            ->setName($input->getString('last_name'), $input->getString('first_name'), $input->getString('middle_name'))
            ->setPhone($contacts[ContactKind::Phone->value])
            ->setEmail($contacts[ContactKind::Email->value]);

        $password = $input->getString('password');
        $refusal = '' === $password ? null : Password::refusal($password);

        return $refusal ?? $this->places?->create($place, new Newcomer(
            (string) $user->getLastName(),
            (string) $user->getFirstName(),
            (string) $user->getMiddleName(),
            $user->getPhone(),
            $user->getEmail(),
            $password,
        ));
    }

    /** @return array<string, ?string>|Refusal */
    private function contacts(Request $request, ?User $user): array|Refusal
    {
        $values = [];
        foreach (ContactKind::cases() as $kind) {
            $values[$kind->value] = $request->request->getString($kind->value);
        }

        return null === $user ? Contacts::forms($values) : $this->contacts->free($values, $user);
    }

    private function fill(User $user, Request $request, UserPasswordHasherInterface $hasher): ?Refusal
    {
        $input = $request->request;
        $contacts = $this->contacts($request, $user);
        if ($contacts instanceof Refusal) {
            return $contacts;
        }

        $password = $input->getString('password');
        if ('' !== $password) {
            $refusal = Password::refusal($password);
            if (null !== $refusal) {
                return $refusal;
            }
            $user->setPassword($hasher->hashPassword($user, $password));
        }

        $status = $user->getStatus();

        $user->setComment($input->getString('comment'))
            ->setName($input->getString('last_name'), $input->getString('first_name'), $input->getString('middle_name'))
            ->setPhone($contacts[ContactKind::Phone->value])
            ->setEmail($contacts[ContactKind::Email->value]);

        if ($user !== $this->getUser()) {
            $status = $input->getEnum('status', Status::class, Status::Active);

            if ($this->roles->chosen()) {
                $user->setRole($input->getEnum('role', Role::class, Role::User));
            } elseif (null === $user->getId()) {
                $user->setRole(Role::Admin);
            }
        }

        $this->em->persist($user);
        $this->removal->serve($user, $status);

        return null;
    }
}
