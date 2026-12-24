<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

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
}
