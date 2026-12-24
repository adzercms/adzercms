<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class HomeTest extends SchemaTestCase
{
    use Configuration;

    #[Group('ACMS-UI-0225')]
    public function testChosenPageAnswersAtTheRootAndItsPathLeadsThere(): void
    {
        $this->configure([Home::NAME => 'fixture_guide', Indexing::NAME => '1']);

        $this->client->request('GET', '/?part=2');
        self::assertSame('http://localhost/ index', $this->client->getResponse()->getContent());
        foreach (['/guide', '/guide/'] as $path) {
            $this->client->request('GET', $path.'?part=2');
            self::assertResponseRedirects('http://localhost/?part=2', 301, $path);
        }
        $this->client->request('GET', '/guide/intro');
        self::assertSame('http://localhost/ index', $this->client->getResponse()->getContent(), 'a view of the page keeps its address');

        $urls = self::service(UrlGeneratorInterface::class);
        self::assertSame(['/?part=2', '/guide/intro'], [$urls->generate('fixture_guide', ['part' => 2]), $urls->generate('fixture_guide_part', ['part' => 'intro'])]);
        $this->client->request('GET', '/sitemap.xml');
        $sitemap = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<loc>http://localhost/</loc>', $sitemap);
        self::assertStringNotContainsString('/guide<', $sitemap);
    }

    /** @return iterable<string, array{string}> */
    public static function unchosen(): iterable
    {
        yield 'the page at the root' => [Home::PATH];
        yield 'a page of a removed module' => ['retired_page'];
    }

    #[Group('ACMS-UI-0225')]
    #[DataProvider('unchosen')]
    public function testPagesKeepTheirAddressesWithoutAChosenOne(string $value): void
    {
        $this->store([Home::NAME => $value]);

        $this->client->request('GET', '/guide');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('/guide', self::service(UrlGeneratorInterface::class)->generate('fixture_guide'));
    }

    #[Group('ACMS-UI-0225')]
    public function testPageWithParametersIsNoHome(): void
    {
        self::assertInstanceOf(Refusal::class, self::service(Settings::class)->save(self::service(Catalog::class)->fields()[Home::NAME], 'fixture_shelf'));
    }
}
