<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Controller\Admin;

use AdzerCMS\Balance\OperatorEntries;
use AdzerCMS\Balance\Ui\UserTabs;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Once;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

#[Route('/admin/users/{id}/entry', requirements: ['id' => '\d+'])]
#[IsGranted(Role::ADMIN)]
final class EntryController extends AbstractController
{
    public const FORM = 'admin_user_entry_form';

    public function __construct(private readonly OperatorEntries $forms)
    {
    }

    #[Route('', name: self::FORM, methods: ['GET'])]
    public function form(User $user): Response
    {
        return $this->render('@Balance/admin/_entry.html.twig', ['user' => $user, 'forms' => $this->forms->forms($user)]);
    }

    #[Route('', name: 'admin_user_entry', methods: ['POST'])]
    public function enter(User $user, Request $request, Once $once, Entries $entries): Response
    {
        $fields = array_diff_key($request->request->all(), [CsrfGuard::FIELD => true]);
        $outcome = $once->act('balance.entry', [$user->getId(), http_build_query($fields)], fn (): TranslatableInterface|Refusal => $this->forms->enter($user, $request));
        $this->addFlash(...$outcome instanceof Refusal ? ['error', $outcome->reason] : ['success', $outcome]);

        return $this->redirect($entries->url(AdminEntry::User, ['id' => $user->getId(), 'tab' => UserTabs::BALANCE]) ?? $this->generateUrl(FinanceController::PAGE));
    }
}
