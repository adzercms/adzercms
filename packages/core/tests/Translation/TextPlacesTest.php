<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Translation;

use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Tests\Translation\Fixture\PlacesController;
use AdzerCMS\Core\Text\PlaceKind;
use AdzerCMS\Core\Text\TextPlaces;
use PHPUnit\Framework\Attributes\Group;

final class TextPlacesTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;
    use SplitHosts;

    private const DOMAIN = 'messages';
    private const DAY = '2026-12-01 10:00:00';
    private const CURRENT = '/fixture/places?tab=notes';
    private const FORMER = '/fixture/former?tab=notes';

    #[Group('ACMS-CORE-1216')]
    #[Group('ACMS-CORE-1217')]
    #[Group('ACMS-CORE-1250')]
    public function testShownPageMarksItsTextsForSharedAnswerOrAdministrator(): void
    {
        $this->client->request('GET', self::SITE.'/fixture/site/places');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'));
        $this->client->request('GET', self::CABINET.'/fixture/places');
        self::assertSame(self::shown(PlaceKind::Page, 'fixture_site_places', '/fixture/site/places', true), $this->places(), 'a private answer to a visitor marks nothing');

        $this->admin();
        $this->client->request('GET', self::CABINET.'/fixture/places');
        $this->fragment(self::CABINET.'/fixture/places', self::CABINET.self::CURRENT);
        $this->fragment(self::CABINET.'/fixture/places', self::CABINET.self::FORMER);

        self::assertSame(self::sorted([
            ...self::shown(PlaceKind::Page, 'fixture_places', '/fixture/places', false),
            ...self::shown(PlaceKind::Page, 'fixture_site_places', '/fixture/site/places', true),
            ...self::shown(PlaceKind::Part, 'fixture_places', self::CURRENT, false),
        ]), $this->places());
    }

    #[Group('ACMS-CORE-1250')]
    public function testLetterAndNoticeMarkTheTextsOfTheirEventKind(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('+7 900 111-22-33', 'owner@example.org');
        $notifier = self::service(Notifier::class);
        $notifier->contact('owner@example.org', CoreEvent::PasswordReset, ['url' => 'http://localhost/reset', 'minutes' => 30], $user);
        $notifier->contact('+7 900 111-22-33', CoreEvent::PasswordReset, ['code' => '1234', 'minutes' => 5], $user);
        self::service(TextPlaces::class)->release();

        $places = $this->places();
        self::assertContains([self::DOMAIN, 'core.notice.password_reset.title', PlaceKind::Letter->value, CoreEvent::PasswordReset->key(), null, false], $places);
        self::assertContains([self::DOMAIN, 'core.notice.password_reset.code', PlaceKind::Notice->value, CoreEvent::PasswordReset->key(), null, false], $places);
    }

    #[Group('ACMS-CORE-1218')]
    public function testShowConfirmsPlacesUpToTheLimitRefreshesStaleAndDropsTheGoneOfItsAddress(): void
    {
        $day = new \DateTimeImmutable(self::DAY);
        $later = $day->modify('+2 days');

        self::confirm('home', '/one', false, ['a', 'b'], $day);
        self::confirm('home', '/one', false, ['a'], $day);
        self::confirm('home', '/two', false, ['b'], $day);
        self::confirm('home', '/two', true, ['a', 'b'], $later);
        self::confirm('home', '/three', false, ['a'], $later->modify('+1 hour'));
        self::confirm('news', '/news', false, ['a'], $day);
        self::confirm('team', '/team', false, ['a'], $day);
        self::confirm('works', '/works', false, ['a', 'c'], $day);

        self::assertSame([
            [self::DOMAIN, 'a', 'page', 'home', '/two', true],
            [self::DOMAIN, 'a', 'page', 'news', '/news', false],
            [self::DOMAIN, 'a', 'page', 'team', '/team', false],
            [self::DOMAIN, 'b', 'page', 'home', '/two', true],
            [self::DOMAIN, 'c', 'page', 'works', '/works', false],
        ], $this->places());
    }

    #[Group('ACMS-CORE-1385')]
    public function testSweepDropsThePagesWhoseRouteIsGoneAndKeepsTheLetters(): void
    {
        $day = new \DateTimeImmutable(self::DAY);
        $letter = CoreEvent::PasswordReset->key();
        self::confirm('fixture_places', '/fixture/places', false, ['a'], $day);
        self::confirm('fixture_former', '/fixture/former', false, ['a', 'b'], $day);
        $places = self::service(TextPlaceRepository::class);
        $places->confirm(PlaceKind::Part, 'fixture_places', 'fixture_former', '/fixture/former', false, [[self::DOMAIN, 'c']], $day);
        $places->confirm(PlaceKind::Letter, $letter, null, null, false, [[self::DOMAIN, 'a']], $day);

        $sweep = self::command('adzercms:sweep');
        $sweep->execute([]);

        self::assertStringContainsString('places of texts removed: 3', $sweep->getDisplay());
        self::assertSame(self::sorted([
            [self::DOMAIN, 'a', 'letter', $letter, null, false],
            [self::DOMAIN, 'a', 'page', 'fixture_places', '/fixture/places', false],
        ]), $this->places());
    }

    /** @param list<string> $messages */
    private static function confirm(string $place, string $url, bool $site, array $messages, \DateTimeImmutable $now): void
    {
        self::service(TextPlaceRepository::class)->confirm(PlaceKind::Page, $place, $place, $url, $site, array_map(static fn (string $message): array => [self::DOMAIN, $message], $messages), $now);
    }

    /** @return list<array{string, string, string, string, ?string, bool}> */
    private static function shown(PlaceKind $kind, string $place, string $url, bool $site): array
    {
        return array_map(static fn (string $message): array => [self::DOMAIN, $message, $kind->value, $place, $url, $site], PlacesController::SHOWN);
    }

    /** @return list<array{string, string, string, string, ?string, bool}> */
    private function places(): array
    {
        $places = [];
        foreach (self::service(TextPlaceRepository::class)->shown() as $domain => $messages) {
            foreach ($messages as $message => $shown) {
                foreach ($shown as $place) {
                    $places[] = [$domain, $message, $place['kind']->value, $place['place'], $place['url'], $place['site']];
                }
            }
        }

        return self::sorted($places);
    }

    /**
     * @param list<array{string, string, string, string, ?string, bool}> $places
     *
     * @return list<array{string, string, string, string, ?string, bool}>
     */
    private static function sorted(array $places): array
    {
        sort($places);

        return $places;
    }
}
