<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Admin\AdminBundle;
use AdzerCMS\Admin\Controller\TranslationsController;
use AdzerCMS\Admin\TranslationEditor;
use AdzerCMS\Admin\TranslationScope;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Core\Notice\MailChannel;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class TranslationsWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const DOMAIN = 'messages';
    private const MESSAGE = 'admin.menu.users';

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-CORE-0995')]
    #[Group('ACMS-CORE-1041')]
    #[Group('ACMS-CORE-1223')]
    #[Group('ACMS-US-0004')]
    public function testAdminTranslatesTextOfEachLanguageAndRestoresCatalogOne(): void
    {
        $language = self::service(Language::class);
        $instance = $language->instance();
        $other = (string) array_key_first(array_diff_key($language->choices(), [$instance => true]));
        $catalog = self::phrase(self::MESSAGE);
        $built = static function (): array {
            clearstatcache();
            $files = glob(self::parameter('kernel.build_dir').'/translations/{,engine/}catalogue.*.php', \GLOB_BRACE) ?: self::fail('the build holds no catalogs');

            return array_combine($files, array_map(fileinode(...), $files));
        };
        self::assertSame([[self::text($instance), $catalog]], $this->rows('', $catalog), 'the site language comes first');
        self::assertSame([], $this->rows($other, $catalog));
        $catalogs = $built();

        $this->edit(self::text($other), ['value' => 'Crew']);
        self::assertSame([[self::text($other), 'Crew']], $this->rows($other, 'Crew'));
        self::assertSame($catalog, $this->label(), 'another language keeps the text of the site language');

        $this->edit(self::text($instance), ['value' => 'Команда']);
        self::assertResponseHeaderSame('HX-Trigger', TranslationsController::CHANGED);
        self::assertSame('Команда', $this->label());

        $broken = $this->edit(self::text($instance), ['value' => '{Команда']);
        self::assertSame(self::phrase('core.text.broken'), trim($broken->filter('.flash-error')->text()));
        self::assertSame('Команда', $this->label());

        $this->edit(self::text($instance), ['reset' => '1']);
        self::assertSame($catalog, $this->label());
        $this->client->request('GET', self::text('de'));
        self::assertResponseStatusCodeSame(404);
        self::assertSame($catalogs, $built(), 'the edits and an unknown language leave the catalogs of the build alone');
    }

    #[Group('ACMS-CORE-1264')]
    #[Group('ACMS-US-0004')]
    public function testScopedEditorListsPlainMessagesByPlaceAndChecksDirectEdits(): void
    {
        $scope = new class implements TranslationScope {
            public function place(string $domain, string $message): ?array
            {
                return \in_array($message, ['admin.menu.users', 'admin.modules.replace', 'admin.modules.update'], true)
                    ? ['label' => t('admin.menu.dashboard'), 'route' => 'admin_users', 'parameters' => ['page' => 2]]
                    : null;
            }
        };
        $container = new ContainerBuilder();
        (new AdminBundle())->build($container);
        $container->register('scope', $scope::class)->setAutoconfigured(true);
        $container->register(TranslationEditor::class)->setAutowired(true)->setPublic(true);
        $container->compile();
        self::getContainer()->set(TranslationEditor::class, $container->get(TranslationEditor::class));
        $locale = self::service(Language::class)->instance();
        $label = self::phrase(t('admin.menu.dashboard'));
        $page = $this->client->request('GET', '/admin/references?'.http_build_query(['q' => $label]));
        $links = $page->filter('tr[data-record] td:nth-child(2) a');
        self::assertCount(1, $links);
        self::assertSame($label, $links->text());
        self::assertStringStartsWith('/admin/users?page=2#:~:text=', (string) $links->attr('href'));
        foreach (['admin.menu.modules', 'admin.modules.replace', 'admin.modules.update'] as $message) {
            $url = dirname(self::text($locale)).'/'.$message;
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            $this->post($url, ['value' => 'Changed']);
            self::assertResponseStatusCodeSame(404);
        }
        $error = $this->post(self::text($locale), ['value' => 'Team {name}']);
        self::assertSame(self::phrase(t('admin.translation.plain')), $error->filter('.flash-error')->text());
        self::assertSame(self::phrase(self::MESSAGE), $this->label());
    }

    #[Group('ACMS-CORE-1154')]
    #[Group('ACMS-US-0004')]
    public function testSiteLanguageFindsTextSettingsLeadingToTheirField(): void
    {
        $language = self::service(Language::class);
        $other = (string) array_key_first(array_diff_key($language->choices(), [$language->instance() => true]));
        $fields = self::service(Catalog::class)->fields();
        foreach ([Brand::TITLE => 'Ремонт дизельных двигателей', MailChannel::LOGIN => 'дизельных@example.org'] as $name => $value) {
            self::service(Settings::class)->save($fields[$name], $value);
        }
        $this->em->flush();
        $found = fn (string $language): array => $this->client->request('GET', '/admin/references?'.http_build_query(['q' => 'дизельных', 'language' => $language]))
            ->filter('tr.clickable-row')
            ->each(static fn (Crawler $row): array => [(string) $row->attr('data-href'), ...$row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text()))]);

        self::assertSame(
            [['/admin/settings/brand#setting-'.Brand::TITLE, 'Ремонт дизельных двигателей', self::phrase(t('admin.translations.setting', ['page' => Page::Brand->label(), 'field' => $fields[Brand::TITLE]->label]))]],
            $found(''),
            'a setting of the credentials dialog is not a text of the site',
        );
        self::assertSame([], $found($other), 'settings are texts of the site language');
    }

    private static function text(string $locale): string
    {
        return '/admin/references/translations/'.$locale.'/'.self::DOMAIN.'/'.self::MESSAGE;
    }

    /** @return list<array{string, string}> */
    private function rows(string $language, string $text): array
    {
        return $this->client->request('GET', '/admin/references?'.http_build_query(['q' => $text, 'language' => $language]))
            ->filter('tr.clickable-row[data-record$="/'.self::MESSAGE.'"]')
            ->each(static fn (Crawler $row): array => [(string) $row->attr('data-record'), trim($row->filter('td')->first()->text())]);
    }

    private function label(): string
    {
        return trim($this->client->request('GET', '/admin/users')->filter('a.nav-item[href="/admin/users"]')->text());
    }
}
