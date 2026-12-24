<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing;

use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class UserMessages implements Tabs
{
    public const string KEY = 'notices';

    public function __construct(private SentMessages $sent)
    {
    }

    public function page(): string
    {
        return self::ADMIN_USER;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('mailing.title'), 900)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => '@Mailing/admin/_notices.html.twig', 'context' => $this->sent->ofUser((int) $subject, $request, $sticky)];
    }
}
