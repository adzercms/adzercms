<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\SitePanel;
use AdzerCMS\Pages\Entity\Page;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;

#[Group('ACMS-US-0071')]
final class SitePanelTest extends SchemaTestCase
{
    use Accounts;

    private const PANEL = '#site-panel';
    private const SHOW = '#site-panel-show';

    #[Group('ACMS-UI-0232')]
    #[Group('ACMS-UI-0233')]
    public function testAdministratorGoesFromThePageOfTheSiteToItsRecordAndToTheSectionsOfTheAdminPanel(): void
    {
        $prices = $this->page('Prices', '/prices');
        $home = $this->page('Home', Page::ROOT);
        $this->admin();
        $edit = fn (string $path): array => $this->client->request('GET', $path)->filter(self::PANEL.' a[data-edit]')->each(static fn (Crawler $link): ?string => $link->attr('href'));

        $page = $this->client->request('GET', '/prices');
        self::assertSame('site-panel', $page->filter('body > nav, body > header')->first()->attr('id'), 'the panel stands above the header of the site');
        $links = $page->filter(self::PANEL.' > a')->each(static fn (Crawler $link): ?string => $link->attr('href'));
        self::assertSame(['/admin/pages/'.$prices->getId(), '/admin', '/admin/users'], \array_slice($links, 0, 3));
        self::assertContains('/admin/pages', $links);
        self::assertSame('button', $page->filter(self::PANEL.' > *')->last()->nodeName());

        self::assertSame(['/admin/pages/'.$home->getId()], $edit('/'));
        self::assertSame([], $edit('/shop'), 'the catalog has no record of its own');
        self::assertCount(0, $this->client->request('GET', '/admin/pages/'.$prices->getId().'/preview')->filter(self::PANEL));
    }

    #[Group('ACMS-UI-0232')]
    public function testOnlyTheAdministratorInTheirOwnRecordSeesThePanel(): void
    {
        $this->page('Prices', '/prices');
        $panels = fn (string $path): int => $this->client->request('GET', $path)->filter(self::PANEL.', '.self::SHOW)->count();
        self::assertSame(0, $panels('/prices'), 'a visitor');

        $user = $this->record('79990000005');
        $this->client->loginUser($user);
        self::assertSame(0, $panels('/prices'), 'a user');

        $this->admin();
        self::assertSame(2, $panels('/prices'));
        $this->client->request('GET', '/prices?_switch_user='.$user->getUserIdentifier());
        self::assertSame(0, $panels('/prices'), 'the administrator in the record of a user');
    }

    #[Group('ACMS-UI-0234')]
    public function testHiddenPanelStaysHiddenOnOtherPages(): void
    {
        $this->page('Prices', '/prices');
        $this->admin();
        $hidden = function (): array {
            $page = $this->client->request('GET', '/prices');

            return array_map(static fn (string $part): bool => null !== $page->filter($part)->attr('hidden'), [self::PANEL, self::SHOW]);
        };
        self::assertSame([false, true], $hidden());

        [$name, $value] = explode('=', (string) $this->client->getCrawler()->filter(self::SHOW)->attr('data-cookie'));
        self::assertSame([SitePanel::COOKIE, SitePanel::HIDDEN], [$name, $value]);
        $this->client->getCookieJar()->set(new Cookie($name, $value));
        self::assertSame([true, false], $hidden());
    }

    private function page(string $title, string $path): Page
    {
        $page = new Page($title, $path);
        $page->edit($title, $path, null, true, null);
        $this->em->persist($page);
        $this->em->flush();

        return $page;
    }
}
