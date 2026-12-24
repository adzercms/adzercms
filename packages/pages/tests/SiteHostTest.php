<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Repository\PageRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class SiteHostTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use SplitHosts;

    private const LIST = '/admin/pages';

    #[Group('ACMS-PAGE-0002')]
    #[Group('ACMS-CORE-1089')]
    #[Group('ACMS-US-0071')]
    public function testPageTakesAddressOfCabinetSectionOnSiteHost(): void
    {
        $this->admin();

        $refused = $this->post(self::LIST.'/new', ['title' => 'Pictures', 'path' => '/pages/pictures/hero']);
        self::assertSame(self::phrase(t('pages.refusal.path_route', ['path' => '/pages/pictures/hero'])), trim($refused->filter('.field-refusal')->text()));

        $this->post(self::LIST.'/new', ['title' => 'Profile', 'path' => '/profile']);
        $page = self::service(PageRepository::class)->findOneBy(['path' => '/profile']) ?? self::fail('a section of the cabinet host leaves its address free on the site host');
        $page->edit('Profile', '/profile', null, true, null);
        $this->em->flush();

        $visitor = $this->browser('Visitor', '203.0.113.7');
        self::assertSame('Profile', trim($visitor->request('GET', self::SITE.'/profile')->filter('.site-main h1')->text()));
        $visitor->request('GET', self::CABINET.'/profile');
        self::assertSame(self::CABINET.'/login', $visitor->getResponse()->headers->get('Location'), 'the cabinet host keeps its section');
    }

    #[Group('ACMS-UI-0117')]
    #[Group('ACMS-CORE-1155')]
    #[Group('ACMS-US-0070')]
    public function testSiteFrameLeadsToSiteRootAndCabinetOnTheirHosts(): void
    {
        $home = new Page('Home', Page::ROOT);
        $home->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($home);
        $this->em->flush();

        $page = $this->browser('Visitor', '203.0.113.7')->request('GET', self::SITE.'/');
        self::assertSame('/', $page->filter('.header-logo')->attr('href'));
        self::assertSame(self::CABINET.'/login', $page->filter('.site-entry')->attr('href'));

        $this->admin();
        $preview = $this->client->request('GET', self::LIST.'/'.$home->getId().'/preview');
        self::assertSame(self::SITE.'/', $preview->filter('.header-logo')->attr('href'));

        $this->client->request('GET', self::CABINET.'/');
        self::assertResponseRedirects('/cabinet', null, 'the root of the cabinet host stays the cabinet');
    }

    #[Group('ACMS-CORE-1321')]
    #[Group('ACMS-UI-0230')]
    #[Group('ACMS-US-0107')]
    public function testMenuOfTheSiteEndsWithTheLinkOfTheOtherLanguage(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en', Indexing::NAME => '1']);
        $about = new Page('About', '/about');
        $about->edit('About', '/about', null, true, null);
        $this->em->persist($about);
        $this->em->flush();

        $page = $this->arrive(self::SITE.'/about?from=mail');
        $link = $page->filter('.site-nav > :last-child');
        self::assertSame([self::ZONE.'/about?from=mail', 'en', 'English'], [$link->attr('href'), $link->attr('hreflang'), $link->text()]);
        self::assertCount(1, $page->filter('.menu-toggle'));
        self::assertEqualsCanonicalizing(
            [['ru', self::SITE.'/about'], ['en', self::ZONE.'/about'], ['x-default', self::SITE.'/about']],
            $page->filter('link[rel="alternate"][hreflang]')->each(static fn (Crawler $address): array => [$address->attr('hreflang'), $address->attr('href')]),
        );

        self::assertSame('Русский', $this->arrive(self::ZONE.'/about')->filter('.site-nav > :last-child')->text());
    }
}
