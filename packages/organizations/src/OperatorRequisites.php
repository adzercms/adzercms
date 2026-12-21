<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Module\Registry;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class OperatorRequisites implements Fragment
{
    public function __construct(private RequestStack $requests, private OrganizationRows $rows)
    {
    }

    public static function key(): string
    {
        return Registry::lowerKey(OrganizationsBundle::class);
    }

    public function place(): string
    {
        return self::ADMIN_SETTINGS_MODULE.self::key();
    }

    public function fragment(?int $subject): array
    {
        $request = $this->requests->getCurrentRequest() ?? throw new \LogicException('operator requisites render within a request');

        return ['template' => OrganizationRows::TEMPLATE, 'context' => $this->rows->listing($request, AdminEntry::ModuleSettings->route(), Organizations::OPERATOR, sticky: ['key' => self::key()]) + [
            'heading' => 'organizations.own',
            'actions' => [Organizations::adding(Organizations::OPERATOR)],
        ]];
    }
}
