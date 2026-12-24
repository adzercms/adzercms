<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Notice\MailChannel;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

final class ZonesTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;
    use SplitHosts;

    #[Group('ACMS-CORE-1313')]
    #[Group('ACMS-CORE-1315')]
    public function testZoneHostServesPagesOfTheSiteAndOfTheCabinetByItsOwnLinks(): void
    {
        $this->configure([Indexing::NAME => '1']);

        $this->client->request('GET', self::ZONE.'/guide');
        self::assertSame(self::ZONE.'/guide index', $this->client->getResponse()->getContent());
        $this->client->request('GET', self::ZONE.'/vault/7');
        self::assertResponseIsSuccessful();

        $urls = self::service(UrlGeneratorInterface::class);
        self::assertSame(['/guide', '/vault/7'], [$urls->generate('fixture_guide'), $urls->generate('fixture_vault', ['id' => 7])]);
        self::assertSame(self::CABINET.'/admin/vault/7', $urls->generate('fixture_admin_vault', ['id' => 7]));

        $this->client->request('GET', self::ZONE.'/admin/vault/7?part=2');
        self::assertResponseRedirects(self::CABINET.'/admin/vault/7?part=2', 301);
    }

    #[Group('ACMS-CORE-1333')]
    public function testLinkBuiltForAnotherZoneIsItsWholeAddress(): void
    {
        $zones = self::service(Zones::class);
        $urls = self::service(UrlGeneratorInterface::class);
        $links = static fn (): array => [$urls->generate('fixture_vault', ['id' => 7]), $urls->generate(Indexing::ROBOTS)];

        self::assertSame([self::ZONE.'/vault/7', '/robots.txt'], $zones->within('en', $links));
        self::assertSame(['/vault/7', '/robots.txt'], $zones->within('en', static fn (): array => $zones->within(null, $links)));
        self::assertSame(['/vault/7', '/robots.txt'], $links());
    }

    #[Group('ACMS-CORE-1316')]
    #[Group('ACMS-CORE-1317')]
    public function testMessageLinksTheZoneWhereItsUserRegistered(): void
    {
        $this->configure(self::MAIL);
        $zones = self::service(Zones::class);
        $registration = self::service(Registration::class);
        $visitor = $zones->within('en', static fn () => $registration->open(email: 'visitor@example.org'));
        $owner = $registration->open(email: 'owner@example.org');
        self::assertSame(['en', null], [$visitor->getZone(), $owner->getZone()]);
        $urls = self::service(UrlGeneratorInterface::class);
        self::assertSame(self::ZONE.'/vault/7', $zones->within('en', static fn (): string => $urls->generate('fixture_vault', ['id' => 7], UrlGeneratorInterface::ABSOLUTE_URL)));

        $linked = [];
        foreach ([[$visitor, 'en'], [$owner, null], [$visitor, 'gone']] as [$user, $zone]) {
            self::service(Notifier::class)->notify($user->setZone($zone), CoreEvent::Message, ['subject' => 'Backup', 'text' => 'Backup is done']);
            $linked[] = preg_match('#<a href="(http://[^/"]+)/"#', (string) $this->letter()->getHtmlBody(), $link) ? $link[1] : null;
            self::assertNull($zones->current(), 'the zone of the call is back');
        }

        self::assertSame([self::ZONE, self::CABINET, self::CABINET], $linked);
    }

    #[Group('ACMS-CORE-1316')]
    #[Group('ACMS-CORE-1317')]
    public function testMessageAboutARecordGoesFromTheZoneOfTheRecord(): void
    {
        $this->configure([...self::MAIL, Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);
        $record = (new User())->setZone('en');
        $reader = $this->record('79990000001', 'reader@example.org');
        $speaker = $this->record('79990000002', 'speaker@example.org')->setLanguage('ru');
        $this->em->flush();

        $sent = [];
        foreach ([null, $reader, $speaker] as $user) {
            self::service(Notifier::class)->mail('guest@example.org', CoreEvent::Message, ['subject' => 'Backup', 'text' => 'Backup is done'], user: $user, subject: $record);
            preg_match('#<html lang="(\w+)".*<a href="(http://[^/"]+)/"#s', (string) $this->letter()->getHtmlBody(), $frame);
            $sent[] = \array_slice($frame, 1);
        }

        self::assertSame([['en', self::ZONE], ['en', self::ZONE], ['ru', self::ZONE]], $sent, 'the reader without a choice hears the language of the record');
    }

    #[Group('ACMS-CORE-1319')]
    #[Group('ACMS-UI-0203')]
    public function testSettingOfZoneReplacesTheMainOneInItsZoneAndAnEmptyOneGivesItBack(): void
    {
        $zones = self::service(Zones::class);
        $brand = self::service(Brand::class);
        $titles = static fn (): array => [$brand->title(), $zones->within('en', $brand->title(...))];
        self::assertSame(['site.localhost', 'en.localhost'], $titles(), 'a site without a name goes by the host of the zone');

        $save = self::command('adzercms:setting');
        self::assertSame(Command::SUCCESS, $save->execute(['name' => Brand::TITLE, 'value' => 'Мост']));
        self::assertSame(['Мост', 'Мост'], $titles());

        self::assertSame(Command::SUCCESS, $save->execute(['name' => Field::key(Brand::TITLE, 'en'), 'value' => 'Bridge']));
        self::assertSame(['Мост', 'Bridge'], $titles());

        self::assertSame(Command::SUCCESS, $save->execute(['name' => Field::key(Brand::TITLE, 'en'), 'value' => '']));
        self::assertSame(['Мост', 'Мост'], $titles());

        self::assertSame(Command::INVALID, $save->execute(['name' => Field::key(Brand::THEME, 'en'), 'value' => 'dark']), 'a field without the mark has one value for the site');
    }

    #[Group('ACMS-CORE-1344')]
    public function testFieldOfZonesAloneIsNoSettingOfTheMainSite(): void
    {
        $field = new Field('fixture.currency', t('Currency'), zoneOnly: true);

        self::assertSame([], Catalog::main([$field]));
        self::assertSame(['fixture.currency@en'], array_column(Catalog::at([$field], 'en'), 'name'));
    }

    #[Group('ACMS-CORE-1319')]
    public function testCredentialsAreTheSameInEveryZone(): void
    {
        $this->expectException(\LogicException::class);

        new Field('fixture.token', t('Token'), Type::Secret, zoned: true);
    }

    #[Group('ACMS-CORE-1094')]
    #[Group('ACMS-CORE-1317')]
    public function testZoneSpeaksItsLanguageToVisitorsAndToThoseWhoRegisteredThere(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);

        $spoken = [];
        foreach ([self::SITE, self::ZONE] as $host) {
            $this->client->request('GET', $host.'/guide', server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
            $spoken[] = $this->client->getRequest()->getLocale();
        }
        self::assertSame(['ru', 'en'], $spoken);

        $language = self::service(Language::class);
        self::assertSame(['en', 'ru', 'ru'], [
            $language->of((new User())->setZone('en')),
            $language->of(new User()),
            $language->of((new User())->setZone('en')->setLanguage('ru')),
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function mistakes(): iterable
    {
        yield 'address without a key' => ['https://en.example.org'];
        yield 'address without a scheme' => ['en=en.example.org'];
        yield 'key named twice' => ['en=https://en.example.org, en=https://uk.example.org'];
        yield 'key longer than its column' => ['the-longest-key-of-all=https://en.example.org'];
    }

    #[Group('ACMS-CORE-1313')]
    #[DataProvider('mistakes')]
    public function testMistakenListOfZonesIsRefused(string $zones): void
    {
        $this->expectException(\LogicException::class);

        Hosts::addresses($zones);
    }

    #[Group('ACMS-CORE-1323')]
    public function testDeferredMessageGoesFromTheSenderOfItsZone(): void
    {
        $clock = self::mockTime('2026-10-16 23:30:00');
        $this->configure(self::MAIL + [
            QuietHours::FROM => '22:00',
            QuietHours::TO => '07:00',
            Field::key(MailChannel::SENDER, 'en') => 'robot@en.example.org',
            Field::key(Brand::TITLE, 'en') => 'Bridge',
        ]);
        self::service(Zones::class)->within('en', static fn () => self::service(Notifier::class)->mail('guest@example.org', CoreEvent::Message, ['subject' => 'Backup', 'text' => 'Backup is done']));
        $this->em->clear();
        $clock->sleep(8 * 3600);

        self::assertSame('notices sent: 1, failed: 0', $this->notices());
        [$from] = $this->letter()->getFrom();
        self::assertSame(['robot@en.example.org', 'Bridge'], [$from->getAddress(), $from->getName()]);
    }
}
