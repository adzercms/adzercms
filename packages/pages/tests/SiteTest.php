<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Site\PublicCache;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Tests\Fixture\Lounge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

use function Symfony\Component\Clock\now;

final class SiteTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;

    private const BRAND = 'Village network';

    #[Group('ACMS-PAGE-0003')]
    #[Group('ACMS-PAGE-0006')]
    #[Group('ACMS-PAGE-0011')]
    #[Group('ACMS-PAGE-0013')]
    #[Group('ACMS-PAGE-0015')]
    #[Group('ACMS-PAGE-0016')]
    #[Group('ACMS-US-0070')]
    public function testVisitorSeesPublishedPagesOfBlocksInOrderWithSchema(): void
    {
        $this->configure([Brand::TITLE => self::BRAND, Indexing::NAME => '1']);
        $home = $this->page('Home', Page::ROOT, published: true);
        $this->block($home, 'hero', ['title' => 'Internet for the village', 'text' => "Fast\n**Stable**", 'button' => 'Plans', 'link' => '/tariffs']);
        $this->block($home, 'retired', ['title' => 'Gone module']);
        $this->block($home, 'advantages', ['title' => 'Why us', 'points' => json_encode([['title' => 'Fiber', 'text' => 'To the house']], \JSON_THROW_ON_ERROR)]);
        $this->block($home, 'questions', ['title' => 'Questions', 'pairs' => json_encode([['question' => 'Is there a trial?', 'answer' => 'A **week** free']], \JSON_THROW_ON_ERROR)]);
        $tariffs = $this->page('Tariffs', '/tariffs', published: true, label: 'Plans');
        $this->block($tariffs, 'text', ['text' => 'All plans are *monthly*']);
        $this->page('Draft', '/draft', published: false);

        $page = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(['Internet for the village'], $page->filter('h1')->each(static fn (Crawler $node): string => trim($node->text())), 'the title of the first block is the only H1');
        self::assertSame(['Why us', 'Questions'], $page->filter('h2')->each(static fn (Crawler $node): string => trim($node->text())), 'blocks go in order, a block of a type without its module is not shown');
        self::assertSame('/tariffs', $page->filter('.site-hero a.button')->attr('href'));
        self::assertSame('<strong>Stable</strong>', $page->filter('.site-hero .site-lead strong')->outerHtml(), 'the first screen text is markup');
        self::assertCount(1, $page->filter('.site-entry'), 'the header leads into the cabinet');
        self::assertSame('<strong>week</strong>', $page->filter('.site-questions .prose strong')->outerHtml());
        self::assertSame(['WebSite', 'Organization', 'FAQPage'], self::schema($page));
        self::assertSame(['http://localhost/#website', 'http://localhost/#organization'], self::schema($page, '@id'), 'a node of a module with the same id adds to the node of the brand');

        $page = $this->client->request('GET', '/tariffs');
        self::assertSame(['Tariffs'], $page->filter('h1')->each(static fn (Crawler $node): string => trim($node->text())), 'a first block without a title gives H1 to the page title');
        self::assertSame(['BreadcrumbList'], self::schema($page));
        self::assertStringContainsString('"name":"Plans"', $page->filter('script[type="application/ld+json"]')->text(), 'the crumb is the menu label of the page');

        foreach (['/draft', '/missing'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }

        $sitemap = (string) $this->client->request('GET', '/sitemap.xml')->text();
        self::assertStringContainsString('/tariffs', $sitemap);
        self::assertStringNotContainsString('/draft', $sitemap);

        $this->em->find(Page::class, $home->getId())?->edit('Home', Page::ROOT, null, false, null);
        $this->em->flush();
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/cabinet', null, 'without a published home page the root leads to the cabinet');
    }

    #[Group('ACMS-PAGE-0049')]
    #[Group('ACMS-PAGE-0051')]
    #[Group('ACMS-PAGE-0052')]
    #[Group('ACMS-PAGE-0053')]
    #[Group('ACMS-US-0070')]
    public function testNamedBlockCarriesItsNameAndWindowStandsAfterTheBlocksOfThePage(): void
    {
        $home = $this->page('Home', Page::ROOT, published: true);
        $promo = $this->block($home, 'text', ['title' => 'Promo', 'text' => 'A week free']);
        $about = $this->block($home, 'text', ['title' => 'About us', 'text' => 'We build networks']);
        $page = $this->client->request('GET', '/');
        self::assertSame([0, 0], [$page->filter('dialog.site-window')->count(), $page->filter('head [src*="/pages/window"], head [href*="/pages/window"]')->count()], 'a page without a window loads nothing for it');

        $promo->mark('promo', true);
        $promo->restyle(['' => ['desktop' => ['--backdrop' => '#00000080', 'max-width' => '30rem']]]);
        $about->mark('about', false);
        $this->em->flush();

        $page = $this->client->request('GET', '/');
        self::assertSame(['about'], $page->filter('.site-main > section')->each(static fn (Crawler $block): ?string => $block->attr('id')), 'a window leaves the flow of the page');
        self::assertSame(['About us', 'Promo'], [$page->filter('h1')->text(), $page->filter('.site-main > section ~ dialog.site-window > section#promo h2')->text()], 'the first block of the flow gives H1, not a window before it');
        self::assertSame(['Promo', 1], [$page->filter('dialog.site-window')->attr('aria-label'), $page->filter('dialog.site-window form[method="dialog"] button')->count()]);
        self::assertCount(2, $page->filter('head [src*="/pages/window"], head [href*="/pages/window"]'));
        self::assertStringEndsWith('#promo{max-width:30rem}:has(>#promo){--backdrop:#00000080}', $page->filter('head style')->last()->text(), 'the shade goes to the dialog around the block');
    }

    #[Group('ACMS-PAGE-0007')]
    #[Group('ACMS-US-0070')]
    #[Group('ACMS-US-0071')]
    public function testMenuHoldsPagesSectionsAndLinksInItsOrder(): void
    {
        $this->page('Home', Page::ROOT, published: true);
        $tariffs = $this->page('Tariffs', '/tariffs', published: true, label: 'Plans');
        $contacts = $this->page('Contacts', '/contacts', published: true);
        $draft = $this->page('Draft', '/draft', published: false);
        $this->menu(
            MenuEntry::ofLink('Plans below', '/#tariffs'),
            MenuEntry::ofPage($tariffs),
            MenuEntry::ofPage($draft),
            MenuEntry::ofSection(Lounge::ROUTE),
            MenuEntry::ofSection('retired_section'),
            MenuEntry::ofSection(Lounge::HALL),
            MenuEntry::ofPage($contacts),
            MenuEntry::ofLink('Channel', 'https://t.me/village'),
            MenuEntry::ofSection(Lounge::HALL.'?id=1'),
        );
        $items = static fn (Crawler $page): array => $page->filter('.site-nav a')->each(
            static fn (Crawler $link): array => [trim($link->text()), $link->attr('href'), $link->attr('target'), $link->attr('aria-current')],
        );

        self::assertSame(
            [
                ['Plans below', '/#tariffs', null, null],
                ['Plans', '/tariffs', null, 'page'],
                [Lounge::LABEL, '/admin/pages', null, null],
                [Lounge::HALLS[1], '/admin/pages/2', null, null],
                ['Contacts', '/contacts', null, null],
                ['Channel', 'https://t.me/village', '_blank', null],
                [Lounge::HALLS[0], '/admin/pages/1', null, null],
            ],
            $items($this->client->request('GET', '/tariffs')),
            'items go in the menu order: a page by its menu label or title, a declared section, the sections of one route without those with an item of their own, a link, an https link in a new tab; an unpublished page and an undeclared section stay hidden',
        );
        self::assertSame(
            ['Plans', '/village/tariffs', null, 'page'],
            $items($this->client->request('GET', '/village/tariffs', server: ['SCRIPT_FILENAME' => '/srv/village/index.php', 'SCRIPT_NAME' => '/village/index.php']))[1],
            'the open page is current on a site under a path too',
        );
    }

    /** @param list<string> $current */
    #[Group('ACMS-PAGE-0061')]
    #[Group('ACMS-US-0070')]
    #[DataProvider('openedPages')]
    public function testMenuItemIsCurrentOnThePagesUnderItsAddress(string $opened, array $current): void
    {
        $pages = [];
        foreach (['/offer', '/offer/rules', '/offer/rules/returns', '/offers', '/help', '/help/start'] as $path) {
            $pages[$path] = $this->page($path, $path, published: true);
        }
        $this->menu(
            MenuEntry::ofPage($pages['/offer']),
            MenuEntry::ofPage($pages['/offer/rules']),
            MenuEntry::ofLink('Help', '/help'),
            MenuEntry::ofLink('Help below', '/help#start'),
        );

        self::assertSame($current, $this->client->request('GET', $opened)->filter('.site-nav a[aria-current]')->each(static fn (Crawler $link): string => trim($link->text())));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function openedPages(): iterable
    {
        yield 'the page of the item' => ['/offer', ['/offer']];
        yield 'the longest address of several' => ['/offer/rules/returns', ['/offer/rules']];
        yield 'a page under the address of a link' => ['/help/start', ['Help']];
        yield 'a path sharing the start of an address' => ['/offers', []];
    }

    #[Group('ACMS-PAGE-0021')]
    #[Group('ACMS-US-0070')]
    public function testPagesOfOneSectionAreTabsUnderTheTitle(): void
    {
        $offer = $this->page('Public offer', '/offer', published: true, label: 'Offer');
        $this->page('Appendix 1', '/offer/tariffs', published: true, label: 'Tariffs');
        $this->page('Appendix 2', '/offer/rules', published: true);
        $this->page('Draft appendix', '/offer/draft', published: false);
        $this->page('Offers', '/offers', published: true);
        $tabs = fn (string $path): array => $this->client->request('GET', $path)->filter('.site-title .tabs a')->each(
            static fn (Crawler $tab): array => [trim($tab->text()), (string) $tab->attr('href'), str_contains((string) $tab->attr('class'), 'active')],
        );

        self::assertSame(
            [['Offer', '/offer', false], ['Tariffs', '/offer/tariffs', true], ['Appendix 2', '/offer/rules', false]],
            $tabs('/offer/tariffs'),
            'the section page and its published pages go in the order of the list by the menu label or the title, the open one is current',
        );
        self::assertSame([], $tabs('/offers'), 'a path sharing the start of the section is outside it');

        $this->em->find(Page::class, $offer->getId())?->edit('Public offer', '/offer', null, false, 'Offer');
        $this->em->flush();
        self::assertSame([], $tabs('/offer/tariffs'), 'without the published section page there are no tabs');
    }

    #[Group('ACMS-CORE-1092')]
    #[Group('ACMS-CORE-1093')]
    #[Group('ACMS-CORE-1241')]
    #[Group('ACMS-US-0070')]
    public function testPageWithoutSessionIsSharedByCachesAndWithSessionIsPrivate(): void
    {
        $home = $this->page('Home', Page::ROOT, published: true);
        $this->block($home, 'hero', ['title' => 'Internet for the village', 'button' => 'Plans', 'link' => '#lead']);

        $this->client->request('GET', '/');
        $headers = $this->client->getResponse()->headers;
        self::assertSame([], $headers->getCookies(), 'a page without a session cookie opens no session');
        self::assertTrue($headers->hasCacheControlDirective('public'));
        self::assertSame(['HX-Request'], $this->client->getResponse()->getVary());
        self::assertSame(
            [0, PublicCache::SHARED_MAX_AGE, PublicCache::STALE_IF_ERROR],
            array_map(static fn (string $directive): int => (int) $headers->getCacheControlDirective($directive), ['max-age', 's-maxage', 'stale-if-error']),
            'a browser revalidates the page of a guest, shared caches keep it',
        );
        self::assertFalse($headers->hasCacheControlDirective('stale-while-revalidate'), 'a browser serves no stale page of a guest on a navigation');

        $this->client->request('GET', '/missing');
        self::assertFalse($this->client->getResponse()->headers->hasCacheControlDirective('public'), 'a refusal is not cached');

        $this->client->request('GET', '/login');
        self::assertFalse($this->client->getResponse()->headers->hasCacheControlDirective('public'), 'a page off the site is not shared');
        self::assertSame(['HX-Request'], $this->client->getResponse()->getVary(), 'a stored fragment answers no opening of the page');

        $this->client->loginUser($this->record('79990000010'));
        $this->client->request('GET', '/');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'), 'a page that opened the session stays private');
    }

    #[Group('ACMS-CORE-1203')]
    #[Group('ACMS-US-0070')]
    public function testSitePageRegistersTheWorkerOfTheWholeSite(): void
    {
        $this->page('Home', Page::ROOT, published: true);

        $worker = $this->client->request('GET', '/')->filter('script[data-worker]')->attr('data-worker');
        self::assertSame('/worker.js', $worker, 'the worker at the root of the site holds every page of it');
        $this->client->request('GET', $worker);
        self::assertResponseHeaderSame('Content-Type', 'text/javascript; charset=UTF-8');

        $this->client->request('GET', '/login');
        self::assertCount(0, $this->client->getCrawler()->filter('script[data-worker]'), 'a page off the site registers no worker');
    }

    #[Group('ACMS-CORE-1293')]
    #[Group('ACMS-UI-0222')]
    #[Group('ACMS-US-0070')]
    public function testSiteInstallsAsAnAppUnderItsBrand(): void
    {
        $this->configure([Brand::TITLE => self::BRAND, Brand::COLOR => '#0b5cd5']);
        $this->page('Home', Page::ROOT, published: true);
        $manifest = function (Crawler $home): array {
            $this->client->request('GET', (string) $home->filter('link[rel="manifest"]')->attr('href'));
            self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');

            return (array) json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        };

        $home = $this->client->request('GET', '/');
        $members = ['id' => '/', 'name' => self::BRAND, 'lang' => $home->filter('html')->attr('lang'), 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'theme_color' => '#0b5cd5'];
        self::assertSame($members, $manifest($home), 'without the brand icon the app has no icons');
        self::assertCount(0, $home->filter('link[rel="apple-touch-icon"]'));

        $file = self::parameter('adzercms.files_dir').'/upload/icon.png';
        (new Filesystem())->dumpFile($file, self::dot());
        self::command('adzercms:setting')->execute(['name' => Brand::ICON, 'value' => $file]);
        $home = $this->client->request('GET', '/');
        $installed = $manifest($home);
        $icons = $installed['icons'] ?? null;
        self::assertIsArray($icons);
        self::assertSame(['192x192 any', '512x512 any', '512x512 maskable'], array_map(static fn (array $icon): string => $icon['sizes'].' '.$icon['purpose'], $icons));
        foreach ([...array_column($icons, 'src'), $home->filter('link[rel="apple-touch-icon"]')->attr('href')] as $address) {
            $this->client->request('GET', $address);
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            self::assertStringContainsString('immutable', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        }

        self::assertCount(0, $this->client->request('GET', '/login')->filter('link[rel="manifest"]'), 'a page off the site is no part of the app');
    }

    #[Group('ACMS-UI-0152')]
    #[Group('ACMS-UI-0170')]
    #[Group('ACMS-US-0070')]
    #[Group('ACMS-US-0071')]
    public function testFooterCarriesTheOwnerTextAndTheBrandOfItsYears(): void
    {
        $this->configure([Brand::TITLE => self::BRAND]);
        $this->page('Home', Page::ROOT, published: true);
        $year = (int) now()->format('Y');
        $mark = sprintf('© %d %s', $year, self::BRAND);
        $footer = fn (): Crawler => $this->client->request('GET', '/')->filter('.site-footer');

        self::assertSame($mark, trim($footer()->text()), 'without the owner text and the first year the footer is the brand of the year');

        $this->configure([Brand::SINCE => (string) $year]);
        self::assertSame($mark, trim($footer()->text()), 'the first year of the current one is the year alone');

        $this->configure([Brand::SINCE => (string) ($year - 2), Brand::FOOTER => '[Legal information](/offer)']);
        self::assertSame('/offer', $footer()->filter('.prose a')->attr('href'));
        self::assertStringEndsWith(sprintf('© %d–%d %s', $year - 2, $year, self::BRAND), trim($footer()->text()), 'an earlier first year opens the years of the brand');
    }

    #[Group('ACMS-UI-0169')]
    #[Group('ACMS-US-0071')]
    public function testSitePageTitleEndsWithTheEndingOfTheSite(): void
    {
        $this->page('Home', Page::ROOT, published: true);
        $titles = function (): array {
            $page = $this->client->request('GET', '/');

            return [$page->filter('title')->text(), $page->filter('meta[property="og:title"]')->attr('content')];
        };

        self::assertSame(['Home', 'Home'], $titles(), 'without the ending the title is the page title');
        $this->configure([Brand::TITLE_ENDING => '| VILLAGE.NET']);
        self::assertSame(['Home | VILLAGE.NET', 'Home'], $titles(), 'the ending follows the title after a space, the link card keeps the page title');
    }

    #[Group('ACMS-UI-0177')]
    #[Group('ACMS-UI-0178')]
    #[Group('ACMS-US-0002')]
    public function testHeaderEntryIsLoginButtonForGuestAndMenuForRecord(): void
    {
        $this->page('Home', Page::ROOT, published: true);

        $entry = $this->client->request('GET', '/')->filter('.site-header .site-entry');
        self::assertSame(['a', 'button site-entry'], [$entry->nodeName(), $entry->attr('class')], 'a guest signs in by a button');

        $this->client->loginUser($this->record('79990000005'));
        $entry = $this->client->request('GET', '/')->filter('.site-header .site-entry');
        self::assertSame(['bell-menu', 'account-menu'], $entry->filter('button[popovertarget]')->extract(['popovertarget']), 'a record opens its notices and its menu');
        self::assertSame(self::phrase('theme.site.cabinet'), trim($entry->filter('#account-menu a')->first()->text()), 'the menu leads into the cabinet');
    }

    #[Group('ACMS-UI-0154')]
    #[Group('ACMS-US-0070')]
    public function testHeaderLeadsToCabinetOfAnotherSiteInNewTab(): void
    {
        $this->configure([Brand::CABINET_URL => 'https://cabinet.example.test/']);
        $this->page('Home', Page::ROOT, published: true);

        $entry = $this->client->request('GET', '/')->filter('.site-entry');
        self::assertSame(['https://cabinet.example.test/', '_blank'], [$entry->attr('href'), $entry->attr('target')]);
    }

    private function page(string $title, string $path, bool $published, ?string $label = null): Page
    {
        $page = new Page($title, $path);
        $page->edit($title, $path, null, $published, $label);
        $this->em->persist($page);
        $this->em->flush();

        return $page;
    }

    private function menu(MenuEntry ...$entries): void
    {
        foreach (array_values($entries) as $position => $entry) {
            $entry->place($position);
            $this->em->persist($entry);
        }
        $this->em->flush();
    }

    /** @param array<string, string> $values */
    private function block(Page $page, string $type, array $values): PageBlock
    {
        $block = new PageBlock($page, $type, $values);
        $block->place((int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM page_blocks'));
        $this->em->persist($block);
        $this->em->flush();

        return $block;
    }

    /** @return list<string> */
    private static function schema(Crawler $page, string $key = '@type'): array
    {
        $graph = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 16, \JSON_THROW_ON_ERROR);

        return array_column($graph['@graph'], $key);
    }
}
