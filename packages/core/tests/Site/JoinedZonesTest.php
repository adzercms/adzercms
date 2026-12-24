<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class JoinedZonesTest extends SchemaTestCase
{
    use Configuration;

    private const string ZONES = 'SITE_ZONES';
    private const string MAIN = 'http://localhost';
    private const string ZONE = 'http://en.localhost';

    protected function setUp(): void
    {
        $_SERVER[self::ZONES] = $_ENV[self::ZONES] = 'en='.self::ZONE;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER[self::ZONES], $_ENV[self::ZONES]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function addresses(): iterable
    {
        yield 'main address' => [self::MAIN, 'en', 'ru'];
        yield 'address of a zone' => [self::ZONE, 'ru', 'en'];
    }

    #[Group('ACMS-CORE-1363')]
    #[Group('ACMS-US-0107')]
    #[DataProvider('addresses')]
    public function testGuestReadsAccountPagesInLanguageOfTheAddressNotOfTheBrowser(string $address, string $browser, string $spoken): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);

        $this->client->request('GET', $address.'/fixture/locale', server: ['HTTP_ACCEPT_LANGUAGE' => $browser]);

        self::assertSame($spoken.' '.$spoken, $this->client->getResponse()->getContent());
    }
}
