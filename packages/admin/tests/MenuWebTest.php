<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class MenuWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const PAGE = '/admin/settings/menu';
    private const ITEM = self::PAGE.'/admin/admin_users';

    private string $instance;
    private string $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
        $language = self::service(Language::class);
        $this->instance = $language->instance();
        $this->other = (string) array_key_first(array_diff_key($language->choices(), [$this->instance => true]));
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-CORE-1049')]
    #[Group('ACMS-US-0004')]
    public function testPageListsTheItemsInTheOrderOfTheMenuByTheirGroups(): void
    {
        $names = static fn (Crawler $items): array => $items->each(static fn (Crawler $item): string => trim($item->text()));
        $page = $this->arrive(self::PAGE);
        self::assertContains(self::phrase('core.setting.page.menu'), $names($page->filter('.subnav-layout .subnav-group a')));

        $menu = $names($page->filter('.sidebar-nav .nav-item-label'));
        self::assertNotSame([], $menu);
        self::assertEqualsCanonicalizing($menu, $names($page->filter('#menu tbody td:first-child')));
        $admin = $names($page->filter('.nav-section-admin .nav-item-label'));
        self::assertSame($admin, $names($page->filter('#menu tr[data-record*="/menu/admin/"] td:first-child')));
        self::assertSame($admin, $names($this->arrive(self::PAGE.'?'.http_build_query(['menu_group' => self::phrase('core.menu.admin')]))->filter('#menu tbody td:first-child')));
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-UI-0307')]
    #[Group('ACMS-UI-0308')]
    #[Group('ACMS-US-0004')]
    public function testAdministratorGivesAnItemItsIconAndItsNameInEachLanguage(): void
    {
        $source = $this->shown();
        self::assertSame([$source[0], ''], [$this->arrive(self::ITEM)->filter(self::field($this->instance))->attr('value'), $this->picked()]);

        $this->edit(self::ITEM, ['icon' => MenuIcon::Star->value, 'name' => [$this->instance => 'Команда', $this->other => 'Crew']]);
        self::assertResponseHeaderSame('HX-Redirect', self::PAGE);
        [$name, $sign] = $this->shown();
        self::assertSame('Команда', $name);
        self::assertNotSame($source[1], $sign);
        $row = $this->arrive(self::PAGE)->filter('#menu tr[data-record="'.self::ITEM.'"]');
        self::assertSame(['Команда', $sign], [trim($row->filter('strong')->text()), $row->filter('svg')->html()]);
        self::assertSame(['Crew', MenuIcon::Star->value], [$this->arrive(self::ITEM)->filter(self::field($this->other))->attr('value'), $this->picked()]);

        $this->edit(self::ITEM, ['icon' => '', 'name' => [$this->instance => '', $this->other => '']]);
        self::assertSame($source, $this->shown(), 'an empty field brings the icon and the name of the module back');
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-FLOW-0023')]
    #[Group('ACMS-US-0004')]
    public function testRefusedFieldKeepsItsValueAndTheOthersAreSaved(): void
    {
        $opened = $this->openedAt(self::ITEM);
        $this->edit(self::ITEM, ['icon' => MenuIcon::Star->value, 'name' => [$this->instance => 'Команда', $this->other => 'Crew']]);
        $stale = $this->post(self::ITEM, ['icon' => MenuIcon::Heart->value, 'name' => [$this->instance => 'Люди', $this->other => 'People']] + $opened);
        self::assertSame(array_fill(0, 3, self::phrase('core.form.stale')), $this->refusals($stale));
        self::assertSame(['Люди', 'Команда'], [$stale->filter(self::field($this->instance))->attr('value'), $this->shown()[0]]);

        $broken = $this->edit(self::ITEM, ['icon' => 'absent', 'name' => [$this->instance => '{Команда', $this->other => 'Team']]);
        self::assertCount(2, $this->refusals($broken));
        self::assertContains(self::phrase('core.text.broken'), $this->refusals($broken));
        self::assertSame(['Команда', 'Team', MenuIcon::Star->value], [$this->shown()[0], $this->arrive(self::ITEM)->filter(self::field($this->other))->attr('value'), $this->picked()]);

        $this->client->request('GET', self::PAGE.'/admin/absent');
        self::assertResponseStatusCodeSame(404);
    }

    private static function field(string $locale): string
    {
        return \sprintf('input[name="name[%s]"]', $locale);
    }

    private function picked(): string
    {
        $picked = $this->arrive(self::ITEM)->filter('select[name="icon"] option[selected]');

        return 0 === $picked->count() ? '' : (string) $picked->attr('value');
    }

    /** @return list<string> */
    private function refusals(Crawler $form): array
    {
        return $form->filter('.field-refusal')->each(static fn (Crawler $refusal): string => trim($refusal->text()));
    }

    /** @return array{string, string} */
    private function shown(): array
    {
        $item = $this->client->request('GET', '/admin/users')->filter('a.nav-item[href="/admin/users"]');

        return [trim($item->filter('.nav-item-label')->text()), $item->filter('svg')->html()];
    }
}
