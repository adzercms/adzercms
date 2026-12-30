<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Core\Entity\Text;
use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Text\EditedTexts;
use AdzerCMS\Core\Text\PlaceKind;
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
    private const MESSAGE = 'admin.menu.dashboard';
    private const TEXT = 'Our-crew {name} and friends';
    private const FRAGMENT = '#:~:text=Our%2Dcrew,and%20friends';
    private const SHELF = '/shelf/tales';
    private const SHELF_TITLE = 'Children’s books';
    private const NOTES = '/admin/users?tab=notes';

    #[Group('ACMS-CORE-1219')]
    #[Group('ACMS-US-0004')]
    public function testTextLeadsToItsPagesWithTheTextMarkedAndNamesItsLetter(): void
    {
        $this->admin();
        $locale = self::service(Language::class)->instance();
        $this->em->persist(new Text($locale, self::DOMAIN, 'fixture.shelf', self::SHELF_TITLE));
        $this->em->persist(new Text($locale, self::DOMAIN, self::MESSAGE, self::TEXT));
        $this->em->flush();
        self::service(EditedTexts::class)->forget();
        $places = self::service(TextPlaceRepository::class);
        $key = [[self::DOMAIN, self::MESSAGE]];
        $places->confirm(PlaceKind::Page, 'fixture_shelf', 'fixture_shelf', self::SHELF, true, $key, now());
        $places->confirm(PlaceKind::Part, 'admin_users', 'admin_users', self::NOTES, false, $key, now());
        $places->confirm(PlaceKind::Letter, CoreEvent::PasswordReset->key(), null, null, false, $key, now());

        $screen = $this->client->request('GET', self::CABINET.'/admin/references?'.http_build_query(['q' => 'Our-crew']));
        self::assertResponseIsSuccessful();
        $row = $screen->filter('tr.clickable-row[data-record$="/'.self::MESSAGE.'"]');
        self::assertCount(1, $row);
        $cell = $row->filter('td')->eq(1);

        self::assertSame([
            [self::SITE.self::SHELF.self::FRAGMENT, self::SHELF_TITLE],
            [self::NOTES.self::FRAGMENT, self::phrase(t('admin.menu.users'))],
            [null, self::phrase(t('admin.translations.letter', ['kind' => t(CoreEvent::PasswordReset->key())]))],
        ], $cell->filter('div')->each(static fn (Crawler $place): array => [$place->filter('a')->count() > 0 ? $place->filter('a')->attr('href') : null, trim($place->text())]));
    }

    #[Group('ACMS-CORE-1385')]
    #[Group('ACMS-US-0004')]
    public function testAnAddressThatLeadsToNoneOrAnotherPageIsNoPlaceOfAText(): void
    {
        $this->admin();
        $key = [[self::DOMAIN, 'admin.menu.users']];
        $places = self::service(TextPlaceRepository::class);
        $places->confirm(PlaceKind::Page, 'admin_users', 'admin_users', '/admin/users', false, $key, now());
        $places->confirm(PlaceKind::Page, 'fixture_former', 'fixture_former', '/admin/former', false, $key, now());
        $places->confirm(PlaceKind::Part, 'admin_users', 'fixture_former', '/admin', false, $key, now());

        $row = $this->client->request('GET', self::CABINET.'/admin/references?'.http_build_query(['q' => self::phrase('admin.menu.users')]))
            ->filter('tr.clickable-row[data-record$="/admin.menu.users"]');

        self::assertCount(1, $row);
        self::assertSame(['/admin/users'], array_map(static fn (string $link): string => explode('#', $link)[0], $row->filter('td')->eq(1)->filter('a')->extract(['href'])));
    }
}
