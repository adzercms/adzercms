<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Text\PlaceKind;
use AdzerCMS\Core\Text\Texts;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final class TranslationPlacesWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use SplitHosts;

    private const DOMAIN = 'messages';
    private const MESSAGE = 'admin.menu.users';
    private const TEXT = 'Our-crew {name} and friends';
    private const FRAGMENT = '#:~:text=Our%2Dcrew,and%20friends';
    private const TEAM = '/team/%D0%BB%D0%B8%D0%B7%D0%B0';
    private const NOTES = '/admin/users?tab=notes';

    #[Group('ACMS-CORE-1219')]
    #[Group('ACMS-US-0004')]
    public function testTextLeadsToItsPagesWithTheTextMarkedAndNamesItsLetter(): void
    {
        $this->admin();
        $locale = self::service(Language::class)->instance();
        $places = self::service(TextPlaceRepository::class);
        $key = [[self::DOMAIN, self::MESSAGE]];
        $places->confirm(PlaceKind::Page, 'team_member', self::TEAM, true, $key, now());
        $places->confirm(PlaceKind::Part, 'admin_users', self::NOTES, false, $key, now());
        $places->confirm(PlaceKind::Letter, CoreEvent::PasswordReset->key(), null, false, $key, now());
        self::service(Texts::class)->save($locale, self::DOMAIN, self::MESSAGE, self::TEXT);

        try {
            $cell = $this->client->request('GET', self::CABINET.'/admin/references?'.http_build_query(['q' => 'Our-crew']))
                ->filter('tr.clickable-row[data-record$="/'.self::MESSAGE.'"] td')->eq(1);

            self::assertSame([
                [self::NOTES.self::FRAGMENT, '/admin/users'],
                [self::SITE.self::TEAM.self::FRAGMENT, '/team/лиза'],
                [null, self::phrase(t('admin.translations.letter', ['kind' => t(CoreEvent::PasswordReset->key())]))],
            ], $cell->filter('div')->each(static fn (Crawler $place): array => [$place->filter('a')->count() > 0 ? $place->filter('a')->attr('href') : null, trim($place->text())]));
        } finally {
            self::service(Texts::class)->save($locale, self::DOMAIN, self::MESSAGE, '');
        }
    }
}
