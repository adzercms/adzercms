<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\Controller\Admin\EntryController;
use AdzerCMS\Balance\Operations;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Symfony\Component\Translation\t;

final readonly class UserTabs implements Tabs
{
    public const BALANCE = 'balance';

    public function __construct(
        private UserRepository $users,
        private Operations $operations,
    ) {
    }

    public function page(): string
    {
        return self::ADMIN_USER;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::BALANCE, t('balance.title'), 110)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $user = $this->users->find((int) $subject) ?? throw new NotFoundHttpException();

        return ['template' => '@Balance/admin/_user_balance.html.twig', 'context' => [
            'user' => $user,
            'heading' => t('balance.tab.operations'),
        ] + $this->operations->listing($request, AdminEntry::User->route(), $user, $sticky, creation: [
            ['route' => EntryController::FORM, 'params' => ['id' => $user->getId()], 'label' => t('balance.entry.title')],
        ])];
    }
}
