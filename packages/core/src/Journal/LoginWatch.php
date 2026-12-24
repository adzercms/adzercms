<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Core\Repository\LoginRepository;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Translation\t;

final readonly class LoginWatch implements Owner, Watch
{
    public const string ADDRESSES = 'journal.login_addresses';
    private const int DEFAULT_ADDRESSES = 5;

    public function __construct(private Settings $settings, private LoginRepository $logins)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::ADDRESSES, t('core.setting.journal_login_addresses'), page: Page::General)];
    }

    public function suspicions(\DateTimeImmutable $since): array
    {
        return array_map(
            static fn (array $row): Suspicion => new Suspicion($row['day'], t('core.journal.sign.addresses'), $row['number'], $row['user']),
            $this->logins->scattered($since, max(1, $this->settings->int(self::ADDRESSES, self::DEFAULT_ADDRESSES))),
        );
    }
}
