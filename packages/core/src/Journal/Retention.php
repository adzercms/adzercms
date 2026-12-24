<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Core\Repository\JournalEntryRepository;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Retention implements Owner
{
    public const string KEEP_DAYS = 'journal.keep_days';
    private const int DEFAULT_KEEP_DAYS = 365;

    public function __construct(private Settings $settings, private JournalEntryRepository $entries)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::KEEP_DAYS, t('core.setting.journal_keep_days'), page: Page::General)];
    }

    public function sweep(): int
    {
        return $this->entries->sweep(now()->modify(\sprintf('-%d days', max(1, $this->settings->int(self::KEEP_DAYS, self::DEFAULT_KEEP_DAYS)))));
    }
}
