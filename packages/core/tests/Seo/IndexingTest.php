<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Seo;

use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;
use AdzerCMS\Contracts\Seo\PageSet;
use AdzerCMS\Core\Entity\Text;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Seo\IndexNow;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

final class IndexingTest extends SchemaTestCase
{
    use Configuration;

    #[Group('ACMS-SEO-0025')]
    #[Group('ACMS-SEO-0028')]
    public function testClosedInstanceRefusesCrawlers(): void
    {
        $this->client->request('GET', '/robots.txt');
        self::assertSame("User-agent: *\nDisallow: /\n", $this->client->getResponse()->getContent());

        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/guide/intro');
        self::assertSame('http://localhost/guide noindex', $this->client->getResponse()->getContent());
    }

    #[Group('ACMS-SEO-0024')]
    #[Group('ACMS-SEO-0025')]
    #[Group('ACMS-SEO-0026')]
    #[Group('ACMS-SEO-0027')]
    #[Group('ACMS-SEO-0028')]
    public function testOpenInstanceListsPagesAndClosesServicePaths(): void
    {
        $this->configure([Indexing::NAME => '1']);

        $this->client->request('GET', '/robots.txt');
        $robots = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString("Disallow: /vault/\n", $robots);
        self::assertStringNotContainsString('Disallow: /guide', $robots);
        self::assertStringNotContainsString('Disallow: /shelf/', $robots);
        self::assertStringNotContainsString('Disallow: /setting/', $robots);
        self::assertStringNotContainsString('Disallow: /brand.png', $robots);
        self::assertStringNotContainsString('Disallow: /icon/', $robots);
        self::assertStringContainsString("Clean-param: utm_source&utm_medium&utm_campaign&utm_content&utm_term&yclid&gclid&fbclid\n\nSitemap: http://localhost/sitemap.xml\n", $robots);

        $this->client->request('GET', '/sitemap.xml');
        self::assertSame(['http://localhost/guide', 'http://localhost/shelf/tales'], $this->sitemap('loc'));
        self::assertSame([], $this->sitemap('lastmod'));

        $this->em->persist(new Text('ru', 'messages', 'fixture.guide', 'Справочник'));
        $this->em->flush();
        $this->client->request('GET', '/sitemap.xml');
        self::assertCount(1, $this->sitemap('lastmod'));

        $this->client->request('GET', '/guide/intro');
        self::assertSame('http://localhost/guide index', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/vault/7');
        self::assertSame('http://localhost/vault/7 index', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/shelf/tales.pdf');
        self::assertSame('http://localhost/shelf/tales index', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/shelf/other.pdf');
        self::assertSame('http://localhost/shelf/other.pdf index', $this->client->getResponse()->getContent());
    }

    #[Group('ACMS-SEO-0036')]
    public function testPageOfASetIsFoundWithoutListingTheSet(): void
    {
        $tales = new Page('fixture_shelf', new TranslatableMessage('fixture.shelf'), parameters: ['name' => 'tales']);
        $asked = [];
        $find = static function (array $parameters) use ($tales, &$asked): ?Page {
            $asked[] = $parameters;

            return 'tales' === $parameters['name'] ? $tales : null;
        };
        $declaration = $this->createStub(Pages::class);
        $declaration->method('pages')->willReturn([new PageSet('fixture_shelf', static fn (): array => self::fail('the set is listed'), $find, ['fixture_shelf_file'], [Text::class])]);
        $pages = new PageMap([$declaration], self::service(UrlGeneratorInterface::class), self::service(Home::class));

        self::assertNull($pages->of('fixture_guide'));
        self::assertNull($pages->of('fixture_shelf', ['name' => 'other']));
        self::assertSame($tales, $pages->of('fixture_shelf_file', ['name' => 'tales', 'page' => 7]));
        self::assertSame([['name' => 'other'], ['name' => 'tales', 'page' => '7']], $asked);
        self::assertSame(['fixture_shelf', 'fixture_shelf_file'], $pages->routes());
        self::assertSame([$this->em->getClassMetadata(Text::class)->getTableName()], $pages->tracked($this->em));
    }

    #[Group('ACMS-SEO-0028')]
    public function testPageWithoutRouteHeadsItsAddressUnindexed(): void
    {
        $this->configure([Indexing::NAME => '1']);
        $stack = self::service(RequestStack::class);
        $stack->push(Request::create('http://localhost/missing/page?utm_source=mail'));
        try {
            $head = self::service(Indexing::class)->head();
        } finally {
            $stack->pop();
        }

        self::assertNull($head->page);
        self::assertSame('http://localhost/missing/page', $head->canonical);
        self::assertFalse($head->indexed);
    }

    #[Group('ACMS-SEO-0034')]
    public function testListedCrawlersAreDeniedTheOpenSite(): void
    {
        $this->configure([Indexing::NAME => '1', Indexing::CLOSED => "GPTBot\nClaudeBot"]);

        $this->client->request('GET', '/robots.txt');
        self::assertStringContainsString("\n\nUser-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: /\n\nSitemap: ", (string) $this->client->getResponse()->getContent());
    }

    #[Group('ACMS-SEO-0011')]
    #[Group('ACMS-SEO-0032')]
    #[Group('ACMS-SEO-0033')]
    public function testChangedPagesAreAnnouncedUntilAcceptedWithTheKeyFileOfTheSite(): void
    {
        $key = self::service(IndexNow::class)->key();
        $this->client->request('GET', '/'.$key.'.txt');
        self::assertResponseStatusCodeSame(404);

        $this->configure([Indexing::NAME => '1']);
        $this->client->request('GET', '/'.$key.'.txt');
        self::assertSame($key, $this->client->getResponse()->getContent());
        $this->client->request('GET', '/'.str_repeat('0', 64).'.txt');
        self::assertResponseStatusCodeSame(404);

        $sent = [];
        $answer = static function (int $status) use (&$sent): \Closure {
            return static function (string $method, string $url, array $options) use (&$sent, $status): MockResponse {
                $sent[] = [$url, json_decode((string) $options['body'], true)];

                return new MockResponse('', ['http_code' => $status]);
            };
        };
        self::service(HttpAnswers::class)->respond([$answer(429), $answer(202)]);
        $this->em->persist(new Text('ru', 'messages', 'fixture.guide', 'Справочник'));
        $this->em->flush();
        try {
            self::command('adzercms:indexnow')->execute([]);
            self::fail('a refused announcement passed');
        } catch (\RuntimeException) {
        }
        self::command('adzercms:indexnow')->execute([]);
        self::command('adzercms:indexnow')->execute([]);

        $announcement = ['https://api.indexnow.org/indexnow', ['host' => 'localhost', 'key' => $key, 'keyLocation' => 'http://localhost/'.$key.'.txt', 'urlList' => ['http://localhost/guide']]];
        self::assertSame([$announcement, $announcement], $sent);
    }

    /**
     * @phpstan-impure
     *
     * @return list<string>
     */
    private function sitemap(string $element): array
    {
        $xml = new \SimpleXMLElement((string) $this->client->getResponse()->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return array_map(strval(...), array_values($xml->xpath('//s:url/s:'.$element) ?: []));
    }
}
