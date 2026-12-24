<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ZoneSettingsWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use SplitHosts;

    private const PAGE = '/admin/settings/';

    #[Group('ACMS-CORE-1319')]
    #[Group('ACMS-CORE-1322')]
    #[Group('ACMS-US-0107')]
    public function testTabOfZoneEditsItsOwnValuesOverTheMainOnes(): void
    {
        $this->configure([Brand::TITLE => 'Мост', Brand::LOGO_TITLE => Toggle::On->value]);
        $this->admin();
        $main = self::PAGE.Page::Brand->value;
        $zone = $main.'?zone=en';

        $tabs = $this->client->request('GET', $main)->filter('.subnav-page .tab');
        self::assertSame([['site.localhost', $main], ['en.localhost', $zone]], $tabs->each(static fn (Crawler $tab): array => [trim($tab->text()), (string) $tab->attr('href')]));

        $form = $this->client->request('GET', $zone);
        $title = $form->filter(self::named('input', Brand::TITLE));
        self::assertSame(['', 'Мост'], [$title->attr('value'), $title->attr('placeholder')], 'an empty field shows the value of the main site');
        self::assertSame(self::phrase('theme.field.inherited', ['value' => self::phrase(Toggle::On->label())]), trim($form->filter(self::named('select', Brand::LOGO_TITLE).' option[selected]')->text()));
        self::assertCount(0, $form->filter(self::named('select', Brand::THEME)), 'a field with one value for the site stays on the main tab');

        $this->edit($zone, ['value' => [Field::key(Brand::TITLE, 'en') => 'Bridge', Field::key(Brand::LOGO_TITLE, 'en') => Toggle::Off->value]], ['value' => [Field::key(Brand::LOGO, 'en') => $this->picture('logo.png')]]);
        self::assertResponseRedirects($zone);
        $settings = self::service(Settings::class);
        self::assertSame(['Мост', 'Bridge', Toggle::Off->value], [$settings->get(Brand::TITLE), $settings->get(Field::key(Brand::TITLE, 'en')), $settings->get(Field::key(Brand::LOGO_TITLE, 'en'))]);
        $this->client->request('GET', (string) $this->client->request('GET', $zone)->filter('.picture-preview img')->attr('src'));
        self::assertResponseIsSuccessful();

        $served = [];
        foreach ([self::CABINET, self::ZONE] as $host) {
            $this->client->request('GET', $host.'/setting/'.Brand::LOGO);
            $served[] = $this->client->getResponse()->getStatusCode();
        }
        self::assertSame([404, 200], $served, 'the logo of the zone is served on its host only');

        $this->edit(self::CABINET.$zone, ['value' => [Field::key(Brand::LOGO_TITLE, 'en') => '']]);
        self::assertSame('', self::service(Settings::class)->get(Field::key(Brand::LOGO_TITLE, 'en')));

        $this->client->request('GET', self::CABINET.$main.'?zone=uk');
        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->client->request('GET', self::CABINET.self::PAGE.Page::Extensions->value)->filter('.subnav-page .tab[href*="zone="]'));
    }

    private static function named(string $tag, string $setting): string
    {
        return \sprintf('%s[name="value[%s]"]', $tag, Field::key($setting, 'en'));
    }
}
