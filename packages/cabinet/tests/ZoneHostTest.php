<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Tests;

use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Ui\Entries;
use PHPUnit\Framework\Attributes\Group;

final class ZoneHostTest extends SchemaTestCase
{
    use SplitHosts;

    #[Group('ACMS-CORE-1315')]
    public function testVisitorSignsInOnTheHostOfTheZoneItself(): void
    {
        foreach ([self::SITE => self::CABINET, self::ZONE => self::ZONE] as $host => $cabinet) {
            $this->client->request('GET', $host.'/robots.txt');
            $entries = self::service(Entries::class);

            self::assertSame($host === $cabinet, $entries->shared());
            self::assertStringStartsWith($cabinet.'/', (string) $entries->url(CabinetEntry::Home, absolute: true));
        }
    }
}
