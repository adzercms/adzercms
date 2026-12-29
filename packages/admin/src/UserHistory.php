<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\RecordGroup;
use AdzerCMS\Contracts\Ui\RecordItem;
use AdzerCMS\Contracts\Ui\RecordMenu;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Journal\JournalRows;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class UserHistory implements RecordMenu, Tabs
{
    private const KEY = 'history';

    public function __construct(private JournalRows $rows)
    {
    }

    public function page(): string
    {
        return self::ADMIN_USER;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('admin.user.history'), 950)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => '@Admin/admin/_journal.html.twig', 'context' => $this->rows->history(User::class, (int) $subject, $request, AdminEntry::User->route(), $sticky)];
    }

    public function record(): string
    {
        return self::USER;
    }

    public function items(): array
    {
        return [new RecordItem(RecordGroup::Record, t('admin.user.history'), 200, AdminEntry::User->route(), ['tab' => self::KEY])];
    }
}
