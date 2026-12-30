<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Component\HttpFoundation\Request;

interface Tabs
{
    public const ADMIN_DASHBOARD = 'admin.dashboard';
    public const ADMIN_USER = 'admin.user';
    public const ADMIN_REFERENCES = 'admin.references';
    public const ADMIN_SETTINGS_MODULE = 'admin.settings.module.';
    public const CABINET_HOME = 'cabinet.home';

    public function page(): string;

    /** @return list<Tab> */
    public function tabs(?int $subject): array;

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array{template: string, context: array<string, mixed>, actions?: list<array<string, mixed>>}
     */
    public function tab(string $key, ?int $subject, Request $request, array $sticky): array;
}
