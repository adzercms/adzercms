<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class GuideTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const string MODULES = '/admin/modules';
    private const string GUIDES = '/admin/guides/';
    private const string GUIDE = self::GUIDES.'payments';
    private const string SOURCE = 'https://github.com/adzercms/adzercms/blob/main/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-CORE-1360')]
    #[Group('ACMS-US-0004')]
    public function testModuleLeadsToItsGuideOrToTheOneOfItsLeadModule(): void
    {
        $rows = $this->client->request('GET', self::MODULES);
        foreach (['adzercms/payments' => [self::GUIDE], 'adzercms/balance' => [self::GUIDE], 'adzercms/admin' => []] as $package => $guide) {
            self::assertCount(1, $rows->filter(self::row($package)), $package);
            self::assertSame($guide, self::guides($rows->filter(self::row($package))), $package);
        }
        self::assertSame([self::GUIDE], self::guides($this->client->request('GET', self::MODULES.'/balance')));
        self::assertSame([self::GUIDE], self::guides($this->client->request('GET', '/admin/settings/modules/balance')));
    }

    #[Group('ACMS-CORE-1361')]
    #[Group('ACMS-CORE-1362')]
    #[Group('ACMS-US-0004')]
    public function testGuideReadsOnTheSiteInTheLanguageOfTheAdminPanel(): void
    {
        foreach (['en' => 'Taking payments on the site', 'ru' => 'Приём оплаты на сайте'] as $language => $title) {
            $this->configure([Language::NAME => $language]);
            $guide = $this->client->request('GET', self::GUIDE);

            self::assertSame($title, trim($guide->filter('.card-head h1')->text()));
            self::assertSame(
                [self::MODULES.'?q=adzercms/shop', self::GUIDE.'/manage'],
                array_values(array_filter(array_map(urldecode(...), self::links($guide)), static fn (string $link): bool => str_starts_with($link, '/'))),
                'a page of the guide opens on the site, a module not installed is found in the extensions, the other language is not offered',
            );
            self::assertCount(1, $guide->filter(\sprintf('.prose a[href^="%sdocs/maintenance."][target="_blank"]', self::SOURCE)), 'a page of the engine opens on GitHub');

            $image = $guide->filter('.prose img');
            self::assertSame(self::GUIDE.'/images/'.$language.'/install.png', $image->attr('src'));
            $this->client->request('GET', (string) $image->attr('src'));
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            $response = $this->client->getResponse();
            self::assertInstanceOf(BinaryFileResponse::class, $response);
            [$width, $height] = getimagesize($response->getFile()->getPathname()) ?: [null, null];
            self::assertSame([(string) $width, (string) $height], [$image->attr('width'), $image->attr('height')], 'the page keeps the place of the picture');
        }
    }

    #[Group('ACMS-CORE-1361')]
    public function testOnlyPagesOfAssembledModulesAreShown(): void
    {
        foreach (['shop', 'admin', 'payments/absent', 'payments/images/en/absent.png'] as $absent) {
            $this->client->request('GET', self::GUIDES.$absent);
            self::assertResponseStatusCodeSame(404, $absent);
        }
    }

    private static function row(string $package): string
    {
        return \sprintf('[data-package="%s"]', $package);
    }

    /** @return list<string> */
    private static function guides(Crawler $page): array
    {
        return $page->filter('a.module-guide')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
    }

    /** @return list<string> */
    private static function links(Crawler $page): array
    {
        return $page->filter('.prose a')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
    }
}
