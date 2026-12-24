<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\MenuForm;
use AdzerCMS\Pages\Repository\PageBlockRepository;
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
        $this->page('О нас', '/about');
        self::assertSame(self::ZONE.'/', $this->arrive(self::SITE.'/about')->filter('.site-nav > :last-child')->attr('href'), 'the zone has no such page yet');
        $this->page('About', '/about', 'en');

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

    #[Group('ACMS-PAGE-0063')]
    #[Group('ACMS-PAGE-0064')]
    #[Group('ACMS-PAGE-0065')]
    #[Group('ACMS-US-0107')]
    public function testNewPageOfZoneIsCopyOfPageOfTheMainSite(): void
    {
        $this->admin();
        $about = $this->page('О нас', '/about');
        $about->edit('О нас', '/about', 'Мосты с 1998 года', true, 'Кто мы');
        $about->present(false, true, false);
        $prices = new PageBlock($about, 'text', ['title' => 'Цены', 'text' => 'По запросу']);
        $prices->restyle(['' => ['desktop' => ['color' => '#112233']]]);
        $prices->place(2);
        $this->em->persist($prices);
        $this->em->flush();
        $hero = new PageBlock($about, 'hero', ['title' => 'Мост', 'button' => 'Цены', 'link' => '#block-'.$prices->getId()]);
        $hero->mark('bridge', false);
        $hero->place(1);
        $this->em->persist($hero);
        $this->em->flush();

        $tabs = $this->arrive(self::LIST)->filter('.tabs')->eq(1)->filter('.tab');
        self::assertSame([['site.localhost', self::LIST], ['en.localhost', self::LIST.'?zone=en']], $tabs->each(static fn (Crawler $tab): array => [trim($tab->text()), (string) $tab->attr('href')]));
        $new = (string) $this->arrive(self::LIST.'?zone=en')->filter('button[hx-get*="/new"]')->attr('hx-get');
        $dialog = $this->client->request('GET', $new.'&source='.$about->getId());
        self::assertSame(['О нас', '/about'], [$dialog->filter('input[name="title"]')->attr('value'), $dialog->filter('input[name="path"]')->attr('value')], 'the dialog takes the title and the address of the chosen page');

        $this->post($new, ['source' => (string) $about->getId(), 'title' => 'About', 'path' => '/about']);
        $copy = self::service(PageRepository::class)->ordered('en')[0] ?? self::fail('the page of the zone is not created');
        self::assertSame(['About', '/about', 'Мосты с 1998 года', 'Кто мы', false, false, true], [$copy->getTitle(), $copy->getPath(), $copy->getDescription(), $copy->getMenuLabel(), $copy->isPublished(), $copy->isHeaderHidden(), $copy->isFooterHidden()]);
        [$heroCopy, $pricesCopy] = self::service(PageBlockRepository::class)->of($copy);
        self::assertEquals(
            [['title' => 'Мост', 'button' => 'Цены', 'link' => '#block-'.$pricesCopy->getId()], 'bridge', $prices->getValues(), $prices->getStyle()],
            [$heroCopy->getValues(), $heroCopy->getAnchor(), $pricesCopy->getValues(), $pricesCopy->getStyle()],
            'a link to a block of the page leads to its copy',
        );
        self::assertCount(0, $this->client->request('GET', $new)->filter('select[name="source"]'), 'every page of the main site is in the zone');
        $refused = $this->post($new, ['title' => 'Company', 'path' => '/about']);
        self::assertSame(self::phrase(t('pages.refusal.path_page', ['path' => '/about', 'title' => 'About'])), trim($refused->filter('.field-refusal')->text()));

        $listed = fn (string $list): array => $this->fragment($list)->filter('tbody strong')->each(static fn (Crawler $title): string => $title->text());
        self::assertSame([['О нас'], ['About']], [$listed(self::LIST), $listed(self::LIST.'?zone=en')]);
        $this->client->request('GET', self::LIST.'?zone=uk');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-PAGE-0004')]
    #[Group('ACMS-PAGE-0063')]
    #[Group('ACMS-US-0107')]
    public function testZoneServesItsOwnPageByTheSameAddress(): void
    {
        $this->admin();
        $this->page('О нас', '/about');
        $page = $this->page('About', '/about', 'en');
        $heading = fn (string $address): string => trim($this->arrive($address)->filter('.site-main h1')->text());
        self::assertSame(['О нас', 'About'], [$heading(self::SITE.'/about'), $heading(self::ZONE.'/about')]);

        $record = self::CABINET.self::LIST.'/'.$page->getId();
        self::assertSame('en.localhost', trim($this->arrive($record)->filter('.card-head .badge')->text()));
        $this->edit($record, ['title' => 'Company', 'path' => '/company', 'published' => '1']);
        self::assertSame(self::ZONE.'/company', $this->arrive($record)->filter('.card-actions a[target="_blank"]')->attr('href'));

        $this->client->request('GET', self::ZONE.'/about');
        self::assertResponseRedirects(self::ZONE.'/company', 301);
        self::assertSame('О нас', $heading(self::SITE.'/about'), 'a former address of the zone is an address of the main site');
        $this->client->request('GET', self::SITE.'/company');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-PAGE-0056')]
    #[Group('ACMS-PAGE-0063')]
    #[Group('ACMS-PAGE-0065')]
    #[Group('ACMS-US-0107')]
    public function testOwnerArrangesMenuAndSearchTextsOfZone(): void
    {
        $this->admin();
        $main = $this->page('О нас', '/about');
        $page = $this->page('About', '/about', 'en');
        $menu = self::LIST.'/menu';
        $refused = $this->post($menu.'/new?zone=en', [MenuForm::TARGET => 'page:'.$main->getId()]);
        self::assertSame(self::phrase(t('pages.refusal.menu_target')), trim($refused->filter('.field-refusal')->text()), 'the menu of the zone takes its own pages');
        $this->post($menu.'/new?zone=en', [MenuForm::TARGET => 'page:'.$page->getId()]);
        self::assertResponseHeaderSame('HX-Redirect', $menu.'?zone=en');
        self::assertSame(self::ZONE.'/about', trim($this->fragment($menu.'?zone=en')->filter('tbody tr')->last()->filter('td')->eq(2)->text()));
        self::assertCount(0, $this->fragment($menu)->filter('tbody tr[data-record]'), 'the menu of the main site is not arranged');

        $shop = (string) $this->fragment(self::LIST.'/seo?zone=en')->filter('tbody tr')->reduce(static fn (Crawler $row): bool => self::ZONE.'/shop' === trim($row->filter('td')->eq(1)->text()))->attr('data-record');
        $this->edit($shop, ['title' => 'Bridges to order', 'description' => '']);
        $title = fn (string $host): string => $this->arrive($host.'/shop')->filter('title')->text();
        self::assertSame(['Bridges to order', self::phrase('shop.storefront.title')], [$title(self::ZONE), $title(self::SITE)]);
        $labels = fn (string $host): array => $this->arrive($host.'/about')->filter('.site-nav a')->each(static fn (Crawler $item): string => trim($item->text()));
        self::assertContains('About', $labels(self::ZONE));
        self::assertNotContains('About', $labels(self::SITE));
    }

    #[Group('ACMS-PAGE-0005')]
    #[Group('ACMS-CORE-1333')]
    #[Group('ACMS-US-0107')]
    public function testPreviewShowsPageInItsZone(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en', Field::key(Brand::TITLE, 'en') => 'Bridge']);
        $this->admin();
        $page = $this->page('About', '/about', 'en');
        $this->em->persist(MenuEntry::ofPage($page));
        $this->em->flush();

        $preview = $this->client->request('GET', self::LIST.'/'.$page->getId().'/preview');
        self::assertSame(
            ['en', self::ZONE.'/', self::ZONE.'/about', self::ZONE.'/zone?to='.self::SITE.'/'],
            [$preview->filter('html')->attr('lang'), $preview->filter('.header-logo')->attr('href'), $preview->filter('.site-nav a')->attr('href'), $preview->filter('.site-nav > :last-child')->attr('href')],
        );
        self::assertStringContainsString('Bridge', $preview->filter('.site-footer')->text());
    }

    private function page(string $title, string $path, ?string $zone = null): Page
    {
        $page = new Page($title, $path, $zone);
        $page->edit($title, $path, null, true, null);
        $this->em->persist($page);
        $this->em->flush();

        return $page;
    }
}
