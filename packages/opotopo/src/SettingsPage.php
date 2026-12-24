<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class SettingsPage
{
    public function __construct(private RequestStack $requests, private Entries $entries)
    {
    }

    public static function place(): string
    {
        return Fragment::ADMIN_SETTINGS_MODULE.self::key();
    }

    public function url(?string $table = null): ?string
    {
        return $this->entries->url(AdminEntry::ModuleSettings, ['key' => self::key()] + (null === $table ? [] : ['_fragment' => $table]), true);
    }

    /** @param list<Column> $columns */
    public function table(string $id, array $columns, string $key, bool $live = false): Table
    {
        $request = $this->requests->getCurrentRequest() ?? throw new \LogicException(\sprintf('the table %s renders within a request', $id));

        return Table::of($request, AdminEntry::ModuleSettings->route(), $columns, $key, sticky: ['key' => self::key()], live: $live, id: $id);
    }

    private static function key(): string
    {
        return Registry::lowerKey(OpotopoBundle::class);
    }
}
