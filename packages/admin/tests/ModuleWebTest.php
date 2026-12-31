<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Admin\AssembledModules;
use AdzerCMS\Admin\ModuleScope;
use AdzerCMS\Admin\ModuleSources;
use AdzerCMS\Admin\ModuleState;
use AdzerCMS\Admin\Tests\Fixture\Relayed;
use AdzerCMS\Admin\Tests\Fixture\Steward;
use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Core\Build\Preview;
use AdzerCMS\Core\Composer\Repositories;
use AdzerCMS\Core\Entity\ModuleOperation;
use AdzerCMS\Core\Entity\ModuleSource;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Catalog as ModuleCatalog;
use AdzerCMS\Core\Module\CatalogRow;
use AdzerCMS\Core\Module\Handover;
use AdzerCMS\Core\Module\ModuleAction;
use AdzerCMS\Core\Module\OperationState;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Sources;
use AdzerCMS\Core\Module\Store;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Repository\ModuleOperationRepository;
use AdzerCMS\Core\Repository\ModuleSourceRepository;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Module\CatalogAnswers;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelayGateway;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelaySettings;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Money;
use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Process\Process;

final class ModuleWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use CatalogAnswers;

    private const SENDER = RelayGateway::SETTINGS.RelayGateway::SENDER;
    private const REPOSITORY = 'https://repo.acme.test';
    private const MODULES = '/admin/modules';
    private const COVER = 'https://93.184.216.34/cover.png';
    private const CARD = 'https://opotopo.example.test/ad/';
    private const SOURCES = '/admin/settings/'.ModuleSources::PAGE->value;
    private const SOURCE = '/admin/settings/sources/';
    private const OPERATIONS = '/admin/modules?tab=operations';
    private const SETTINGS = '/admin/settings/modules/';
    private const RELAY = self::SETTINGS.'relay';

    private ?string $tree = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    protected function tearDown(): void
    {
        if (null !== $this->tree) {
            (new Filesystem())->remove($this->tree);
        }
        parent::tearDown();
    }

    #[Group('ACMS-CORE-0023')]
    #[Group('ACMS-CORE-0981')]
    #[Group('ACMS-US-0004')]
    public function testSectionBuildsOnlyItsActiveTabOpeningOnAllExtensions(): void
    {
        $modules = self::service(AssembledModules::class)->modules();
        $listing = $this->client->request('GET', self::MODULES);
        $tabs = $listing->filter('nav.tabs a.tab[href*="tab="]')->each(static fn (Crawler $tab): string => trim($tab->text()));

        self::assertSame(
            [self::phrase(ExtensionType::all()), self::phrase('admin.operations.title')],
            [$tabs[0] ?? null, ...\array_slice($tabs, -1)],
        );
        foreach (['' => 'rows', '?tab=theme' => 'rows', '?tab=operations' => 'operations', '?tab=absent' => 'rows'] as $query => $table) {
            self::assertSame(
                [$table],
                $this->client->request('GET', self::MODULES.$query)->filter('#rows, #operations')->each(static fn (Crawler $built): string => (string) $built->attr('id')),
                'only the active tab is built',
            );
        }
        self::assertSame(
            [...array_map(self::phrase(...), ['admin.modules.name', 'admin.modules.version', 'admin.modules.repository', 'core.column.status']), ''],
            $listing->filter('#rows thead th')->each(static fn (Crawler $head): string => trim($head->text())),
        );
        $assembled = [];
        foreach (self::service(ModuleCatalog::class)->rows()['rows'] as $row) {
            $key = strtolower((string) $row->key);
            if ($row->selected && isset($modules[$key])) {
                $assembled[$row->name] = $key;
            }
        }
        self::assertArrayHasKey('adzercms/admin', $assembled);
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $key): string => '/admin/modules/'.$key, array_values($assembled)),
            self::cards($listing),
            'a row of an assembled module opens its card',
        );
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $key): string => self::SETTINGS.$key, array_values(array_filter($assembled, static fn (string $key): bool => $modules[$key]['settings']))),
            $listing->filter('#rows td.row-actions a')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            'a module with settings leads to its settings page',
        );
        self::assertStringContainsString(self::phrase($modules['admin']['description']), self::cell($listing, 'adzercms/admin', self::phrase('admin.modules.name'))->text(),
            'an assembled module tells what it does in the language of the reader');
        self::assertSame(self::phrase(ModuleState::Enabled->label()), trim(self::cell($listing, 'adzercms/admin', self::phrase('core.column.status'))->text()));
        self::assertSame(['/admin/modules/admin'], self::cards($this->fragment(self::MODULES.'?q='.urlencode(self::phrase($modules['admin']['description'])))),
            'the search goes by what the module does too');

        self::assertSame(self::phrase($modules['admin']['description']), trim($this->client->request('GET', '/admin/modules/admin')->filter('.page-lead')->text()),
            'the card tells what the module does above its details');
        self::assertSame([self::RELAY], $this->client->request('GET', '/admin/modules/relay')->filter('.card-actions a[href^="/admin/settings/"]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            'the card of a module with settings leads to its settings page');

        $this->client->request('GET', '/admin/modules/absent');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-CORE-0023')]
    #[Group('ACMS-CORE-0999')]
    #[Group('ACMS-US-0004')]
    public function testTypesOfCatalogRowsGoAsTabsInCatalogOrderWithThemesAsCards(): void
    {
        $this->tree();
        $this->answerCatalog();
        $this->listed(['acme/look', 'acme/site', 'acme/till']);
        $this->offer('acme/look', '1.0.0', provide: ['adzercms/theme-implementation' => '1.0.0']);
        $this->offer('acme/site', '1.0.0');
        $this->offer('acme/till', '1.0.0', provide: ['adzercms/sms-implementation' => '1.0.0']);
        $this->stores[Store::DEFAULT] = [
            ['name' => 'acme/site', 'type' => ExtensionType::Template->value, 'demo' => 'https://site.example.test'],
            ['name' => 'acme/look', 'type' => ExtensionType::Theme->value, 'demo' => 'https://look.example.test', 'images' => [self::COVER]],
            ['name' => 'adzercms/admin', 'demo' => 'https://admin.example.test', 'images' => [self::COVER]],
        ];
        $this->pictures = [self::COVER => self::dot()];
        self::command('adzercms:modules')->execute([]);
        $page = $this->client->request('GET', self::MODULES);
        $text = static fn (Crawler $node): string => trim($node->text());

        self::assertSame(
            array_map(self::phrase(...), [ExtensionType::all(), ExtensionType::Module->tab(), ExtensionType::Integration->tab(), ExtensionType::Theme->tab(), ExtensionType::Template->tab(), 'admin.operations.title']),
            $page->filter('nav.tabs a.tab')->each($text),
            'a type goes as a tab while the catalog has its rows',
        );
        self::assertSame(['acme/site', 'acme/look'], \array_slice(self::packages($page), 0, 2), 'the rows go in the order of the extension catalog');

        $templates = $this->client->request('GET', self::MODULES.'?tab='.ExtensionType::Template->value)->filter('#rows');
        self::assertSame(['acme/site'], self::firstCells($templates, 'strong'));
        self::assertSame(['https://site.example.test'], $templates->filter('a.demo')->each(static fn (Crawler $link): string => (string) $link->attr('href')));

        $cards = $this->client->request('GET', self::MODULES.'?tab='.ExtensionType::Theme->value)->filter('#rows');
        self::assertCount(0, $cards->filter('table'), 'themes go as cards');
        $themes = array_map(static fn (CatalogRow $row): string => $row->name, array_filter(self::service(ModuleCatalog::class)->rows()['rows'], static fn (CatalogRow $row): bool => ExtensionType::Theme === $row->type));
        self::assertSame(array_values($themes), $cards->filter('article.offer-card')->each(static fn (Crawler $card): string => (string) $card->attr('data-package')));
        $look = $cards->filter('article.offer-card[data-package="acme/look"]');
        self::assertSame('https://look.example.test', $look->filter('a.demo')->attr('href'));
        $this->client->request('GET', (string) $look->filter('img.offer-cover')->attr('src'));
        self::assertResponseIsSuccessful('the cover of a theme is its own copy');
        self::assertResponseHeaderSame('Content-Type', 'image/webp');
        $card = $this->client->request('GET', '/admin/modules/admin');
        self::assertCount(1, $card->filter('.extension-images img'), 'the card of a module shows the images of its entry');
        self::assertSame('https://admin.example.test', $card->filter('a.demo')->attr('href'));
        $rows = $this->client->request('GET', self::MODULES)->filter('#rows');
        self::assertGreaterThan(0, $rows->filter('.extension-images img')->count(), 'a row of the list shows the images of its entry');
        self::assertSame([self::phrase(ModuleAction::Install->label())], $look->filter('.offer-actions button')->each($text));

        $this->post((string) $look->filter('.offer-actions form')->attr('action'));
        self::assertResponseRedirects(self::MODULES.'?tab='.ExtensionType::Theme->value, message: 'an action of a card returns to its tab');
    }

    #[Group('ACMS-CORE-0053')]
    #[Group('ACMS-CORE-1049')]
    #[Group('ACMS-CORE-1050')]
    #[Group('ACMS-US-0004')]
    public function testModuleSettingsLiveOnItsSettingsPageOnly(): void
    {
        $page = $this->client->request('GET', self::RELAY);
        $badge = \sprintf('[name="value[%s]"]', RelaySettings::BADGE);
        self::assertCount(0, $page->filter($badge), 'a module field naming a system page leaves the module page');
        self::assertCount(1, $this->client->request('GET', '/admin/settings/'.Page::Brand->value)->filter($badge));
        self::assertSame('Relay', trim($page->filter('.subnav-item.active')->text()), 'a module without a title goes by its key');
        $integrations = array_column(array_merge(...array_column(array_filter(self::subnav($page), static fn (array $group): bool => self::phrase('admin.settings.integrations') === $group[0]), 1)), 1, 0);
        self::assertContains('Relay', $integrations[self::phrase(CoreKind::Sms->label())] ?? [], 'a kind module goes to the integrations under its kind');
        $this->client->submit($page->selectButton(self::phrase('core.action.save'))->form([
            \sprintf('value[%s]', self::SENDER) => 'VILLAGE',
            \sprintf('value[%s]', RelaySettings::SIGNATURE) => 'Village',
        ]));

        self::assertResponseRedirects(self::RELAY);
        self::assertSame('VILLAGE', self::service(Settings::class)->get(self::SENDER), 'credentials of the switch');
        self::assertSame('Village', self::service(Settings::class)->get(RelaySettings::SIGNATURE), 'own setting of the module');

        foreach (array_keys(self::service(Catalog::class)->system()) as $system) {
            $names = $this->client->request('GET', '/admin/settings/'.$system)->filter('form [name]')->each(static fn (Crawler $node): string => (string) $node->attr('name'));
            foreach ([self::SENDER, RelaySettings::SIGNATURE] as $name) {
                self::assertNotContains(\sprintf('value[%s]', $name), $names, 'the system pages do not repeat the module page');
            }
        }

        $this->client->request('GET', self::SETTINGS.'absent');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-CORE-1153')]
    public function testFeatureModuleClosesModuleManagementToTheRequest(): void
    {
        $links = fn (string $path, string $href): int => $this->client->request('GET', $path)->filter(\sprintf('a[href="%s"]', $href))->count();
        self::assertGreaterThan(0, $links('/admin', self::MODULES));
        self::assertGreaterThan(0, $links('/admin/settings', self::SOURCES));

        self::service(Steward::class)->open = false;
        self::assertSame(0, $links('/admin', self::MODULES), 'the menu has no extensions section');
        self::assertSame(0, $links('/admin/settings', self::SOURCES), 'the settings have no extensions page');
        foreach ([self::MODULES, '/admin/modules/admin', self::OPERATIONS, self::SOURCE.'new'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/', null, $path);
        }
        $this->client->request('GET', self::SOURCES);
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-CORE-1003')]
    #[Group('ACMS-US-0004')]
    public function testSettingsPageOfExternalServiceGuidesToItsCredentials(): void
    {
        $steps = $this->client->request('GET', self::RELAY)->filter('ol li');

        self::assertSame(['Open '.RelayGateway::KEYS, 'Issue a token and copy it into Relay token'], $steps->each(static fn (Crawler $step): string => trim($step->text())));
        self::assertSame(RelayGateway::KEYS, $steps->filter('a')->attr('href'), 'the address of a step leads to the service');
    }

    #[Group('ACMS-CORE-0934')]
    #[Group('ACMS-CORE-0147')]
    #[Group('ACMS-CORE-0981')]
    #[Group('ACMS-US-0004')]
    public function testModulesListOfferedAndInstalledPackagesOfCatalogSnapshotByStatusAndCategory(): void
    {
        $this->answerCatalog();
        $this->listed(['acme/till', 'acme/shop', 'adzercms/admin']);
        $this->offer('acme/till', '1.2.0', provide: ['adzercms/sms-implementation' => '1.0.0'], categories: ['messaging'], translations: ['ru' => 'Касса acme']);
        $this->offer('acme/shop', '1.0.0', categories: ['commerce']);
        $this->branch('adzercms/admin', '1.0.x-dev');
        self::command('adzercms:modules')->execute([]);
        $idle = array_values(array_filter(self::service(ModuleCatalog::class)->rows()['rows'], static fn (CatalogRow $row): bool => null !== $row->installed && !$row->selected))[0] ?? self::fail('the tree has no installed module outside the suite');
        $listing = $this->client->request('GET', self::MODULES)->filter('#rows');
        $cells = static fn (string $name, string ...$columns): array => array_map(static fn (string $column): string => trim(self::cell($listing, $name, self::phrase($column))->text()), $columns);

        self::assertSame(
            ['1.2.0', 'repo.packagist.org', self::phrase(ModuleState::Available->label())],
            $cells('acme/till', 'admin.modules.version', 'admin.modules.repository', 'core.column.status'),
        );
        self::assertSame(
            [InstalledVersions::getPrettyVersion('adzercms/admin').' '.self::phrase('admin.modules.update', ['version' => '1.0.x-dev']), self::phrase(ModuleState::Enabled->label())],
            $cells('adzercms/admin', 'admin.modules.version', 'core.column.status'),
            'an installed module names its version and the newer one of the catalog',
        );
        self::assertSame([self::phrase(ModuleState::Disabled->label())], $cells($idle->name, 'core.column.status'));

        $names = fn (string $query): array => self::packages($this->fragment(self::MODULES.'?'.$query));
        $category = $names('category=messaging');
        self::assertContains('acme/till', $category);
        self::assertNotContains('acme/shop', $category);
        self::assertNotContains('adzercms/admin', $category);
        self::assertEqualsCanonicalizing(['acme/till', 'acme/shop'], $names('status='.ModuleScope::Available->value));
        $engine = array_filter(self::service(ModuleCatalog::class)->rows()['rows'], static fn (CatalogRow $row): bool => null !== $row->installed && Registry::engine($row->name));
        self::assertEqualsCanonicalizing(array_column($engine, 'name'), $names('status='.ModuleScope::Updatable->value));
        $installed = $names('status='.ModuleScope::Installed->value);
        self::assertContains('adzercms/admin', $installed);
        self::assertContains($idle->name, $installed);
        self::assertNotContains('acme/till', $installed);

        $this->admin('79990000002')->setLanguage('ru');
        $this->em->flush();
        $russian = $this->client->request('GET', self::MODULES)->filter('#rows');
        $described = static fn (string $name): string => trim(self::cell($russian, $name, self::phrase('admin.modules.name', locale: 'ru'))->filter('.muted')->text());
        self::assertSame(
            ['Касса acme', 'Package acme/shop', Registry::installed()->package($idle->name)->description->translations['ru'] ?? self::fail('the installed module is not described in Russian')],
            [$described('acme/till'), $described('acme/shop'), $described($idle->name)],
            'a module tells what it does in the language of the reader, installed or not, without a translation — in the source',
        );
        $title = Registry::installed()->package($idle->name)->title->translations['ru'] ?? self::fail('the installed module has no Russian title');
        $titled = static fn (string $name): string => trim(self::extension($russian, $name)->filter('td strong')->text());
        self::assertSame([$title, 'acme/shop'], [$titled($idle->name), $titled('acme/shop')], 'a row goes by the title of the module, without a title — by the package');
        self::assertContains($idle->name, $names('q='.rawurlencode($title)), 'the search takes the title');
    }

    #[Group('ACMS-CORE-0960')]
    #[Group('ACMS-US-0004')]
    public function testVersionWithoutMarkGoesAfterConfirmation(): void
    {
        $this->tree();
        $this->answerCatalog();
        $this->listed(['acme/till', 'acme/shop']);
        $this->offer('acme/till', '1.2.0');
        $this->offer('acme/shop', '1.0.0');
        $this->mark('acme/till', self::commit('acme/till', '1.2.0'));
        self::command('adzercms:modules')->execute([]);
        $page = $this->client->request('GET', self::MODULES);
        $version = static fn (string $name): string => trim(self::cell($page->filter('#rows'), $name, self::phrase('admin.modules.version'))->text());

        self::assertSame(['1.2.0 '.self::phrase('admin.modules.verified'), '1.0.0'], [$version('acme/till'), $version('acme/shop')]);
        self::assertSame([null], self::confirmations($page, 'acme/till'));
        self::assertSame([self::phrase('admin.modules.unverified', ['package' => 'acme/shop'])], self::confirmations($page, 'acme/shop'));
    }

    #[Group('ACMS-CORE-1117')]
    #[Group('ACMS-US-0004')]
    public function testPaidModuleNamesItsPriceAndLeadsToPurchaseOnOpotopoUntilInstalled(): void
    {
        $this->answerCatalog();
        $this->listed(['acme/till', 'acme/shop', 'adzercms/admin']);
        $this->offer('acme/till', '1.2.0', opotopo: ['url' => self::CARD.'1', 'price' => '1500.00']);
        $this->offer('acme/shop', '1.0.0');
        $this->offer('adzercms/admin', '9.0.0', opotopo: ['url' => self::CARD.'2', 'price' => '900.00']);
        self::command('adzercms:modules')->execute([]);
        $page = $this->client->request('GET', self::MODULES);
        $purchases = static fn (string $name): array => self::extension($page, $name)
            ->filter('td.row-actions a[target="_blank"]')
            ->each(static fn (Crawler $link): array => [trim($link->text()), $link->attr('href')]);

        self::assertSame([[self::phrase('admin.modules.buy'), self::CARD.'1']], $purchases('acme/till'));
        self::assertSame('1.2.0 '.self::phrase(Money::rubles('1500.00')), trim(self::cell($page->filter('#rows'), 'acme/till', self::phrase('admin.modules.version'))->text()));
        self::assertSame([], $purchases('acme/shop'), 'a free module');
        self::assertSame([], $purchases('adzercms/admin'), 'an installed module');
    }

    #[Group('ACMS-US-0004')]
    #[DataProvider('replacements')]
    public function testInstallingModuleOfSingleKindConfirmsReplacingTheSelectedOneInOneWindow(bool $verified, string $unverified): void
    {
        $this->answerCatalog();
        $this->listed(['acme/look']);
        $this->offer('acme/look', '1.0.0', provide: ['adzercms/theme-implementation' => '1.0.0']);
        if ($verified) {
            $this->mark('acme/look', self::commit('acme/look', '1.0.0'));
        }
        self::command('adzercms:modules')->execute([]);
        $replaced = array_values(array_filter(self::service(ModuleCatalog::class)->rows()['rows'], static fn (CatalogRow $row): bool => $row->selected && CoreKind::Theme === $row->kind))[0] ?? self::fail('the suite selects no theme');

        self::assertSame(
            [self::phrase('admin.modules.replace', ['action' => ModuleAction::Install->value, 'package' => 'acme/look', 'replaced' => self::phrase($replaced->package->title->fallback($replaced->name)), 'unverified' => $unverified])],
            self::confirmations($this->client->request('GET', self::MODULES), 'acme/look'),
        );
    }

    /** @return iterable<string, array{bool, string}> */
    public static function replacements(): iterable
    {
        yield 'verified version' => [true, 'no'];
        yield 'version without the mark' => [false, 'yes'];
    }

    /** @param list<string> $committed */
    #[Group('ACMS-CORE-0145')]
    #[Group('ACMS-CORE-0991')]
    #[Group('ACMS-CORE-1258')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('commits')]
    public function testOperationOnSiteUnderGitCommitsItsPathsAfterRefresh(ModuleAction $action, string $package, ?string $site, array $committed): void
    {
        $tree = $this->repository($this->tree($site));
        if (ModuleAction::Install === $action) {
            $this->answerCatalog();
            $this->listed([$package]);
            $this->offer($package, '1.0.0');
            self::command('adzercms:modules')->execute([]);
        }

        $this->post(\sprintf('/admin/modules/operation/%s?package=%s', $action->value, $package));
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => $package]) ?? self::fail('the operation is not filed');
        $git = static fn (string ...$arguments): string => trim((new Process(['git', ...$arguments], $tree))->mustRun()->getOutput());

        self::assertSame(OperationState::Done, $operation->getState(), (string) $operation->getOutput());
        self::assertSame([\sprintf('%s module %s', ucfirst($action->value), $package), ...$committed], array_values(array_filter(explode("\n", $git('show', '--name-only', '--format=%s', 'HEAD')))));
        self::assertSame('', $git('status', '--porcelain'), 'the commit takes every change of the operation');
        $hook = file($tree.'/committed.env', \FILE_IGNORE_NEW_LINES) ?: [];
        self::assertContains('ADZERCMS_REFRESHED='.realpath($tree), $hook);
        self::assertSame([], array_values(array_intersect(
            ['SYMFONY_DOTENV_VARS', ...explode(',', (string) $_SERVER['SYMFONY_DOTENV_VARS'])],
            array_map(static fn (string $line): string => explode('=', $line)[0], $hook),
        )), 'the hook of the commit takes nothing of the environment files of the site');
        self::assertSame(0, (new Process([\dirname(__DIR__, 2).'/core/bin/adzercms-refresh'], $tree, ['ADZERCMS_REFRESHED' => realpath($tree)]))->run(), 'the refresh of the commit hook leaves the site refreshed by the operation');
    }

    /** @return iterable<string, array{ModuleAction, string, ?string, list<string>}> */
    public static function commits(): iterable
    {
        yield 'enable' => [ModuleAction::Enable, 'adzercms/sms-pilot', null, ['.env']];
        yield 'install' => [ModuleAction::Install, 'acme/shop', __DIR__.'/Fixture/site', ['.env', 'composer.json', 'composer.lock']];
    }

    /** @param array<string, string> $parameters */
    #[Group('ACMS-CORE-1123')]
    #[Group('ACMS-CORE-0990')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('dirt')]
    public function testSiteUnderGitRefusesOperationOverChangesOutsideHistory(string $file, string $content, string $refusal, array $parameters): void
    {
        $tree = $this->repository($this->tree());
        file_put_contents($tree.'/'.$file, $content);

        $this->post('/admin/modules/operation/enable?package=adzercms/sms-pilot');
        $refused = self::service(Tree::class)->refresh('Enable module adzercms/sms-pilot', [], $tree.'/var/stage', static fn (): array => ['SMS_MODULES' => 'SmsPilot'], static fn () => self::fail('a refused operation transfers nothing'), static fn () => self::fail('a refused operation returns nothing'));

        self::assertSame(self::phrase($refusal, $parameters), self::toast($this->arrive(self::MODULES), 'error'));
        self::assertNull(self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'adzercms/sms-pilot']));
        self::assertSame(self::phrase($refusal, $parameters), $refused instanceof Refusal ? self::phrase($refused->reason) : self::fail('the hold does not refuse'));
        self::assertFileDoesNotExist($tree.'/var/refreshed.env');
    }

    /** @return iterable<string, array{string, string, string, array<string, string>}> */
    public static function dirt(): iterable
    {
        yield 'uncommitted change' => ['notes.txt', 'draft', 'core.module.refusal.uncommitted', ['paths' => 'notes.txt']];
        yield 'selection in .env.local' => ['.env.local', "SMS_MODULES=Stale\n", 'core.module.refusal.local', ['names' => 'SMS_MODULES']];
    }

    #[Group('ACMS-CORE-1238')]
    #[Group('ACMS-US-0004')]
    public function testCommitDuringPreparationRefusesOperation(): void
    {
        $tree = $this->repository($this->tree());
        $stage = static function () use ($tree): array {
            file_put_contents($tree.'/notes.txt', 'noted');
            foreach ([['add', '--all'], ['commit', '--quiet', '--message', 'Notes']] as $arguments) {
                (new Process(['git', ...$arguments], $tree))->mustRun();
            }

            return ['SMS_MODULES' => 'SmsPilot'];
        };

        $refused = self::service(Tree::class)->refresh('Enable module adzercms/sms-pilot', [], $tree.'/var/stage', $stage, static fn () => self::fail('a refused operation transfers nothing'), static fn () => self::fail('a refused operation returns nothing'));

        self::assertSame(self::phrase('core.module.refusal.moved'), $refused instanceof Refusal ? self::phrase($refused->reason) : self::fail('the hold does not refuse'));
        self::assertFileDoesNotExist($tree.'/var/refreshed.env');
    }

    #[Group('ACMS-CORE-1235')]
    #[Group('ACMS-CORE-1237')]
    #[Group('ACMS-US-0004')]
    public function testRefusedCommitOfOperationReturnsSiteUnderGit(): void
    {
        $tree = $this->repository($this->tree());
        $git = static fn (string ...$arguments): string => trim((new Process(['git', ...$arguments], $tree))->mustRun()->getOutput());
        $git('config', 'core.hooksPath', __DIR__.'/Fixture/refusing');
        $head = $git('rev-parse', 'HEAD');

        $this->post('/admin/modules/operation/enable?package=adzercms/sms-pilot');
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'adzercms/sms-pilot']) ?? self::fail('the operation is not filed');

        self::assertSame([OperationState::Failed, 'refused by the hook'], [$operation->getState(), $operation->getOutput()]);
        self::assertSame([$head, ''], [$git('rev-parse', 'HEAD'), $git('status', '--porcelain')], 'neither the index nor the files keep the change of the operation');
        self::assertFileDoesNotExist($tree.'/.env');
    }

    #[Group('ACMS-CORE-0935')]
    #[Group('ACMS-CORE-0936')]
    #[Group('ACMS-CORE-0937')]
    #[Group('ACMS-US-0004')]
    public function testCatalogRowFilesOperationOfItsActionsOnePerPackage(): void
    {
        $this->tree();
        $this->answerCatalog();
        $this->listed(['acme/shop', 'adzercms/admin']);
        $this->offer('acme/shop', '1.0.0');
        $this->branch('adzercms/admin', '1.0.x-dev');
        self::command('adzercms:modules')->execute([]);

        $rows = self::service(ModuleCatalog::class)->rows()['rows'];
        $idle = array_values(array_filter($rows, static fn (CatalogRow $row): bool => null !== $row->installed && !$row->selected && CoreKind::Theme !== $row->kind))[0] ?? self::fail('the tree has no installed module outside the suite');
        $chosen = array_values(array_filter($rows, static fn (CatalogRow $row): bool => $row->selected && CoreKind::Admin !== $row->kind))[0] ?? self::fail('the suite selects no module beside the admin panel');
        $labels = static fn (ModuleAction ...$actions): array => array_map(static fn (ModuleAction $action): string => self::phrase($action->label()), $actions);
        $page = $this->client->request('GET', self::MODULES);
        self::assertSame($labels(ModuleAction::Install), self::actions($page, 'acme/shop'));
        self::assertSame($labels(ModuleAction::Update), self::actions($page, 'adzercms/admin'));
        self::assertSame($labels(ModuleAction::Update, ModuleAction::Disable, ModuleAction::Remove), self::actions($page, $chosen->name), 'a lagging package of the engine gives the update to its every installed row');
        self::assertSame($labels(ModuleAction::Update, ModuleAction::Enable, ModuleAction::Remove), self::actions($page, $idle->name));

        $this->post('/admin/modules/operation/install?package=acme/shop');
        self::assertResponseRedirects(self::MODULES, message: 'the operation shows its progress in its row');
        $this->post('/admin/modules/operation/remove?package=acme/shop');
        $page = $this->arrive(self::MODULES);
        self::assertSame(self::phrase('core.module.refusal.action'), self::toast($page, 'error'));
        self::assertSame([], self::actions($page, 'acme/shop'), 'a row with an open operation takes no other one');
        self::assertSame(
            self::phrase(OperationState::Pending->label()).' '.self::phrase(ModuleAction::Install->label()),
            trim(self::cell($page->filter('#rows'), 'acme/shop', self::phrase('core.column.status'))->text()),
        );
        $this->post('/admin/modules/operation/enable?package='.$idle->name);
        $this->post('/admin/modules/operation/enable?package='.$idle->name);
        self::assertSame(self::phrase('core.module.refusal.open', ['package' => $idle->name]), self::toast($this->arrive(self::MODULES), 'error'));
        $page = $this->client->request('GET', self::OPERATIONS);
        self::assertSame(
            [[$idle->name, self::phrase(ModuleAction::Enable->label()), self::phrase(OperationState::Pending->label())], ['acme/shop', self::phrase(ModuleAction::Install->label()), self::phrase(OperationState::Pending->label())]],
            $page->filter('#operations tbody tr')->each(static function (Crawler $row): array {
                $cells = $row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text()));

                return [$row->filter('td strong')->text(), $cells[1], array_last($cells)];
            }),
        );
        self::assertSame(
            [$idle->name],
            $this->client->request('GET', self::OPERATIONS.'&operations_action='.ModuleAction::Enable->value)
                ->filter('#operations tbody tr td:first-child strong')->each(static fn (Crawler $cell): string => trim($cell->text())),
            'the action filter narrows the operations by their field',
        );

        $running = self::service(ModuleOperationRepository::class)->inState(OperationState::Pending)[0] ?? self::fail('the operation is not filed');
        $running->start();
        $this->em->flush();
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $interrupted = self::service(ModuleOperationRepository::class)->find($running->getId()) ?? self::fail('the operation is gone');
        self::assertSame([OperationState::Failed, self::phrase('core.module.refusal.interrupted')], [$interrupted->getState(), $interrupted->getOutput()]);
    }

    #[Group('ACMS-CORE-1279')]
    #[DataProvider('transfers')]
    public function testOperationWithoutProcessIsDoneOnceItsBuildIsLive(string $live, OperationState $state, ?string $refusal): void
    {
        $this->tree();
        $this->answerCatalog();
        $this->listed([]);
        $operation = new ModuleOperation('adzercms/admin', ModuleAction::Update);
        $operation->start();
        $operation->build('b2');
        $this->em->persist($operation);
        $this->em->flush();
        $_SERVER['APP_BUILD_DIR'] = $this->tree.'/var/build';
        try {
            self::service(Kernel::class, 'kernel')->builds()->switchTo($live);
            self::command('adzercms:modules')->execute([]);
        } finally {
            unset($_SERVER['APP_BUILD_DIR']);
        }

        $this->em->refresh($operation);
        self::assertSame([$state, null === $refusal ? null : self::phrase($refusal)], [$operation->getState(), $operation->getOutput()]);
    }

    /** @return iterable<string, array{string, OperationState, ?string}> */
    public static function transfers(): iterable
    {
        yield 'transferred' => ['b2', OperationState::Done, null];
        yield 'returned' => ['b1', OperationState::Failed, 'core.module.refusal.interrupted'];
    }

    #[Group('ACMS-CORE-0936')]
    #[Group('ACMS-CORE-1000')]
    #[Group('ACMS-CORE-1002')]
    #[Group('ACMS-US-0004')]
    public function testThemePreviewBuildsAsideAndMarksOperatorUntilExit(): void
    {
        $tree = $this->repository($this->tree());
        file_put_contents($tree.'/notes.txt', 'draft');
        $this->answerCatalog();
        $this->listed([]);
        self::command('adzercms:modules')->execute([]);
        $labels = static fn (string|ModuleAction ...$actions): array => array_map(static fn (string|ModuleAction $action): string => self::phrase(\is_string($action) ? $action : $action->label()), $actions);
        $preview = self::service(Kernel::class, 'kernel')->preview();

        self::assertSame($labels(ModuleAction::Enable, ModuleAction::Preview, ModuleAction::Remove), self::actions($this->client->request('GET', self::MODULES), 'adzercms/threadbare'));
        $this->post('/admin/modules/operation/preview?package=adzercms/underlay');
        self::assertSame(self::phrase('core.module.refusal.migrations'), self::toast($this->arrive(self::MODULES), 'error'));

        $this->post('/admin/modules/operation/preview?package=adzercms/threadbare');
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'adzercms/threadbare']) ?? self::fail('the operation is not filed');
        $built = file($tree.'/built.env', \FILE_IGNORE_NEW_LINES) ?: [];

        self::assertSame([OperationState::Done, null], [$operation->getState(), $operation->getOutput()], 'a change of the tree does not refuse the preview');
        self::assertContains('THEME_MODULE=Threadbare', $built, 'the preview builds the selection with the theme');
        self::assertContains('ARGUMENTS=--preview', $built);
        self::assertContains('ADZERCMS_ENTRY='.$tree, $built, 'the preview build runs under the hold of the job');
        self::assertFileDoesNotExist($tree.'/var/refreshed.env', 'the preview neither migrates nor switches the instance');
        self::assertSame("?? notes.txt\n", (new Process(['git', 'status', '--porcelain'], $tree))->mustRun()->getOutput(), 'the preview leaves the tree and the selection as they are');

        $preview->keep('Threadbare');
        try {
            self::assertSame($labels('admin.modules.preview', ModuleAction::Enable, ModuleAction::Remove), self::actions($this->client->request('GET', self::MODULES), 'adzercms/threadbare'));
            $this->post('/admin/modules/theme/preview?package=adzercms/underlay');
            self::assertSame(self::phrase('core.module.refusal.action'), self::toast($this->arrive(self::MODULES), 'error'), 'a theme without a ready preview takes no mark');

            $this->post('/admin/modules/theme/preview?package=adzercms/threadbare');
            self::assertResponseRedirects(self::service(Entries::class)->home());
            $mark = self::cookie(Preview::COOKIE) ?? self::fail('the preview sets no mark');
            $secret = self::getContainer()->getParameter('kernel.secret');
            self::assertIsString($secret);
            self::assertSame('Threadbare', Preview::marked((string) $mark->getValue(), time(), $secret));
            self::assertSame([true, Cookie::SAMESITE_LAX], [$mark->isHttpOnly(), $mark->getSameSite()]);

            $this->post('/preview/exit', [Back::FIELD => self::MODULES.'?tab=theme']);
            self::assertResponseRedirects(self::MODULES.'?tab=theme', message: 'the exit goes back to the page');
            self::assertTrue(self::cookie(Preview::COOKIE)?->isCleared(), 'the exit drops the mark');
        } finally {
            $preview->drop();
        }
    }

    #[Group('ACMS-CORE-1123')]
    #[Group('ACMS-CORE-1124')]
    #[Group('ACMS-CORE-0944')]
    #[Group('ACMS-CORE-0967')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('refreshes')]
    public function testEnablingRefreshesSiteOnNewSelectionBeforeWritingIt(?string $refusal, OperationState $state, string $environment): void
    {
        $tree = $this->tree();
        file_put_contents($tree.'/.env.local', "APP_SECRET=kept\nSMS_MODULES=Stale\n");
        if (null !== $refusal) {
            file_put_contents($tree.'/refusal', $refusal);
        }
        $sources = self::service(Sources::class);
        $sources->add(self::REPOSITORY);
        $sources->grant(self::service(ModuleSourceRepository::class)->findOneBy(['url' => self::REPOSITORY]) ?? self::fail('the source is not kept'), '', 'secret');

        $this->post('/admin/modules/operation/enable?package=adzercms/sms-pilot');
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'adzercms/sms-pilot']) ?? self::fail('the operation is not filed');
        $refreshed = file($tree.'/var/refreshed.env', \FILE_IGNORE_NEW_LINES) ?: [];

        self::assertContains('SMS_MODULES=SmsPilot', $refreshed, 'the refresh builds the new selection');
        self::assertContains('COPY='.$tree.'/var/stage', $refreshed, 'the site takes the selection built in the copy of the operation');
        self::assertDirectoryDoesNotExist($tree.'/var/stage');
        self::assertContains('PHP_BINARY='.\PHP_BINARY, $refreshed);
        self::assertContains('ADZERCMS_ENTRY='.$tree, $refreshed, 'the refresh runs under the hold of the job');
        self::assertContains('COMPOSER_AUTH={"bearer":{"repo.acme.test":"secret"}}', $refreshed, 'Composer of the refresh takes credentials of the own sources');
        self::assertSame([], preg_grep('/^(APP_SECRET|SYMFONY_DOTENV_VARS)=/', $refreshed), 'the refresh reads the environment files itself');
        self::assertSame([$state, $refusal], [$operation->getState(), $operation->getOutput()]);
        self::assertSame($environment, file_get_contents($tree.'/.env.local'));
    }

    /** @return iterable<string, array{?string, OperationState, string}> */
    public static function refreshes(): iterable
    {
        yield 'refreshed' => [null, OperationState::Done, "APP_SECRET=kept\nSMS_MODULES=SmsPilot\n"];
        yield 'refresh failed' => ['migration failed', OperationState::Failed, "APP_SECRET=kept\nSMS_MODULES=Stale\n"];
    }

    /** @param list<string> $locked */
    #[Group('ACMS-CORE-0940')]
    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-1178')]
    #[Group('ACMS-CORE-1237')]
    #[Group('ACMS-CORE-1282')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('compositions')]
    public function testComposerOperationRunsInStagedCopyCommittedOnlyOnSuccess(ModuleAction $action, string $package, OperationState $state, array $locked, bool $zipped = false, ?string $check = null, ?string $failure = null): void
    {
        $tree = $this->tree(__DIR__.'/Fixture/site');
        foreach (array_filter(['verify-refusal' => $check, 'refusal' => $failure]) as $file => $output) {
            file_put_contents($tree.'/'.$file, $output);
        }
        $this->answerCatalog();
        $this->listed([$package]);
        ModuleAction::Update === $action ? $this->branch($package, '1.0.x-dev') : $this->offer($package, '1.0.0');
        if ($zipped) {
            $this->post(self::SOURCE.'zip', [], ['archive' => $this->archive(['composer.json' => json_encode(self::manifest($package, '1.0.0'), \JSON_THROW_ON_ERROR)])]);
        }
        self::command('adzercms:modules')->execute([]);

        $this->post(\sprintf('/admin/modules/operation/%s?package=%s', $action->value, $package));
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => $package]) ?? self::fail('the operation is not filed');
        $lock = json_decode((string) file_get_contents($tree.'/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents($tree.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($state, $operation->getState(), (string) $operation->getOutput());
        self::assertEqualsCanonicalizing($locked, array_column($lock['packages'], 'name'));
        self::assertEqualsCanonicalizing($locked, array_keys($manifest['require']));
        self::assertSame(
            OperationState::Done === $state ? [...$zipped ? ['adzercms-zip'] : [], 'adzercms-base-'.array_search(Repositories::PACKAGIST, Sources::BASE, true)] : [],
            array_values(array_filter(array_column($manifest['repositories'], 'name'), Sources::entry(...))),
            'the repositories carry the ZIP directory while it holds archives, then the base repositories with packages',
        );
        self::assertSame([], array_filter([$tree.'/var/stage', $tree.'/var/previous'], is_dir(...)));
        self::assertSame(OperationState::Done === $state || null !== $failure, is_file($tree.'/var/refreshed.env'), 'the refresh follows a committed change only');
        self::assertStringContainsString($failure ?? (null === $check ? '' : $check.' in '.$tree.'/var/stage'), (string) $operation->getOutput(), 'the check of the staged copy refuses the transfer');
    }

    /** @return iterable<string, array{0: ModuleAction, 1: string, 2: OperationState, 3: list<string>, 4?: bool, 5?: ?string, 6?: string}> */
    public static function compositions(): iterable
    {
        yield 'install' => [ModuleAction::Install, 'acme/shop', OperationState::Done, ['acme/shop', 'adzercms/sms-pilot', 'adzercms/theme']];
        yield 'install refused by Composer' => [ModuleAction::Install, 'acme/absent', OperationState::Failed, ['adzercms/sms-pilot', 'adzercms/theme']];
        yield 'update of an engine package' => [ModuleAction::Update, 'adzercms/sms-pilot', OperationState::Done, ['adzercms/sms-pilot', 'adzercms/theme']];
        yield 'remove' => [ModuleAction::Remove, 'adzercms/sms-pilot', OperationState::Done, ['adzercms/theme']];
        yield 'install of an uploaded ZIP' => [ModuleAction::Install, 'acme/zipped', OperationState::Done, ['acme/zipped', 'adzercms/sms-pilot', 'adzercms/theme'], true];
        yield 'install refused by the check of the copy' => [ModuleAction::Install, 'acme/shop', OperationState::Failed, ['adzercms/sms-pilot', 'adzercms/theme'], false, 'container of the copy fails'];
        yield 'install returned after a failed migration' => [ModuleAction::Install, 'acme/shop', OperationState::Failed, ['adzercms/sms-pilot', 'adzercms/theme'], false, null, 'migration failed'];
    }

    /** @param list<string> $locked */
    #[Group('ACMS-CORE-0993')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('installations')]
    public function testInstallingEnablesModuleBySelectionOfStagedCopy(?string $refusal, OperationState $state, array $locked, ?string $selection): void
    {
        $tree = $this->tree(__DIR__.'/Fixture/site');
        if (null !== $refusal) {
            file_put_contents($tree.'/selection-refusal', $refusal);
        }
        $this->answerCatalog();
        $this->listed(['acme/shop']);
        $this->offer('acme/shop', '1.0.0');
        self::command('adzercms:modules')->execute([]);

        $this->post('/admin/modules/operation/install?package=acme/shop');
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'acme/shop']) ?? self::fail('the operation is not filed');
        $lock = json_decode((string) file_get_contents($tree.'/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame([$state, $refusal], [$operation->getState(), $operation->getOutput()]);
        self::assertEqualsCanonicalizing($locked, array_column($lock['packages'], 'name'));
        self::assertSame(null === $selection ? [] : [$selection], array_values(preg_grep('/^MODULES=/', is_file($tree.'/var/refreshed.env') ? file($tree.'/var/refreshed.env', \FILE_IGNORE_NEW_LINES) ?: [] : []) ?: []), 'the refresh builds the selection with the installed module');
        self::assertSame(null === $selection ? '' : $selection."\n", is_file($tree.'/.env.local') ? file_get_contents($tree.'/.env.local') : '');
    }

    /** @return iterable<string, array{?string, OperationState, list<string>, ?string}> */
    public static function installations(): iterable
    {
        yield 'enabled' => [null, OperationState::Done, ['acme/shop', 'adzercms/sms-pilot', 'adzercms/theme'], 'MODULES=Shop'];
        yield 'selection refused' => ['module "Shop" requires module "Till" selected in MODULES', OperationState::Failed, ['adzercms/sms-pilot', 'adzercms/theme'], null];
    }

    #[Group('ACMS-CORE-0940')]
    #[Group('ACMS-US-0004')]
    public function testInstallingBringsEnginePackagesToTheSameState(): void
    {
        $tree = $this->tree(__DIR__.'/Fixture/site');
        $pilot = $tree.'/modules/sms-pilot/composer.json';
        file_put_contents($pilot, json_encode(['version' => '1.1.0'] + (array) json_decode((string) file_get_contents($pilot), true, flags: \JSON_THROW_ON_ERROR), \JSON_THROW_ON_ERROR));
        $this->answerCatalog();
        $this->listed(['acme/shop']);
        $this->offer('acme/shop', '1.0.0');
        self::command('adzercms:modules')->execute([]);

        $this->post('/admin/modules/operation/install?package=acme/shop');
        self::command('adzercms:modules')->execute([]);
        $lock = json_decode((string) file_get_contents($tree.'/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertEquals(['acme/shop' => '1.0.0', 'adzercms/sms-pilot' => '1.1.0', 'adzercms/theme' => '1.0.0'], array_column($lock['packages'], 'version', 'name'));
    }

    #[Group('ACMS-CORE-1268')]
    #[Group('ACMS-US-0004')]
    public function testUpdateSelectsModulesItsVersionsRequire(): void
    {
        $tree = $this->tree(__DIR__.'/Fixture/site');
        file_put_contents($tree.'/selection-required', "MODULES=Till\n");
        $this->answerCatalog();
        $this->listed(['adzercms/sms-pilot']);
        $this->branch('adzercms/sms-pilot', '1.0.x-dev');
        self::command('adzercms:modules')->execute([]);

        $this->post('/admin/modules/operation/update?package=adzercms/sms-pilot');
        self::command('adzercms:modules')->execute([]);
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => 'adzercms/sms-pilot']) ?? self::fail('the operation is not filed');

        self::assertSame(OperationState::Done, $operation->getState(), (string) $operation->getOutput());
        self::assertContains('MODULES=Till', file($tree.'/var/refreshed.env', \FILE_IGNORE_NEW_LINES) ?: [], 'the refresh builds the completed selection');
        self::assertSame("MODULES=Till\n", file_get_contents($tree.'/.env.local'));
    }

    /** @param list<string> $locked */
    #[Group('ACMS-CORE-0992')]
    #[Group('ACMS-US-0004')]
    #[DataProvider('removals')]
    public function testRemovingEnabledModuleDisablesItInTheSameOperation(string $package, OperationState $state, ?string $selection, array $locked): void
    {
        $tree = $this->tree(__DIR__.'/Fixture/site');
        $this->answerCatalog();
        $this->listed([]);
        self::command('adzercms:modules')->execute([]);
        $kept = [$_SERVER['SMS_MODULES'] ?? null, $_ENV['SMS_MODULES'] ?? null];
        $_SERVER['SMS_MODULES'] = $_ENV['SMS_MODULES'] = 'SmsPilot';

        try {
            $this->post(\sprintf('/admin/modules/operation/remove?package=%s', $package));
            self::command('adzercms:modules')->execute([]);
        } finally {
            [$_SERVER['SMS_MODULES'], $_ENV['SMS_MODULES']] = $kept;
        }
        $this->em->clear();
        $operation = self::service(ModuleOperationRepository::class)->findOneBy(['package' => $package]) ?? self::fail('the operation is not filed');
        $lock = json_decode((string) file_get_contents($tree.'/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($state, $operation->getState(), (string) $operation->getOutput());
        self::assertEqualsCanonicalizing($locked, array_column($lock['packages'], 'name'));
        self::assertSame(null === $selection ? [] : [$selection], array_values(preg_grep('/^SMS_MODULES=/', is_file($tree.'/var/refreshed.env') ? file($tree.'/var/refreshed.env', \FILE_IGNORE_NEW_LINES) ?: [] : []) ?: []), 'the refresh builds the selection without the removed module');
        self::assertSame(null === $selection ? '' : $selection."\n", is_file($tree.'/.env.local') ? file_get_contents($tree.'/.env.local') : '');
    }

    /** @return iterable<string, array{string, OperationState, ?string, list<string>}> */
    public static function removals(): iterable
    {
        yield 'enabled module' => ['adzercms/sms-pilot', OperationState::Done, 'SMS_MODULES=', ['adzercms/theme']];
        yield 'module an enabled one depends on' => ['adzercms/theme', OperationState::Failed, null, ['adzercms/sms-pilot', 'adzercms/theme']];
    }

    #[Group('ACMS-CORE-0143')]
    #[Group('ACMS-CORE-0944')]
    #[Group('ACMS-CORE-1051')]
    #[Group('ACMS-CORE-1120')]
    #[Group('ACMS-US-0004')]
    public function testOwnSourcesShareCredentialsOfTheirHostAndShowUnavailability(): void
    {
        $page = $this->client->request('GET', self::SOURCES);
        $base = $page->filter('#sources tbody tr');
        self::assertCount(1, $page->filter(\sprintf('form [name="value[%s]"]', Store::NAME)), 'the extension catalog address goes on the page of the sources');
        self::assertSame([Store::DEFAULT, ...Sources::BASE], self::sources($page));
        self::assertCount(0, $base->reduce(static fn (Crawler $row): bool => !str_contains($row->text(), Opotopo::API))->filter('td.row-actions form, td.row-actions a, td.row-actions button'), 'a base source is neither dropped nor edited');

        $this->connect(self::REPOSITORY.'/one');
        self::assertResponseRedirects(self::SOURCES, message: 'a source returns to the page of the sources');
        $this->connect(self::REPOSITORY.'/two');
        $this->connect(self::REPOSITORY.'/one');
        self::assertSame(self::phrase('core.module.source.taken', ['url' => self::REPOSITORY.'/one']), self::toast($this->arrive(self::SOURCES), 'error'));
        $one = self::service(ModuleSourceRepository::class)->findOneBy(['url' => self::REPOSITORY.'/one']) ?? self::fail('the source is not kept');
        $dialog = $this->client->request('GET', self::SOURCE.$one->getId().'/credentials');
        $this->client->submit($dialog->selectButton(self::phrase('core.action.save'))->form(['token' => 'secret'], 'POST'));
        $this->connect(self::REPOSITORY.'/three');

        $this->answerCatalog();
        $this->listed([]);
        $this->unavailable = [self::REPOSITORY];
        $this->stores[Store::DEFAULT] = null;
        self::command('adzercms:modules')->execute([]);
        $sources = $this->client->request('GET', self::SOURCES)->filter('#sources');
        foreach (['one', 'two', 'three'] as $path) {
            self::assertSame(self::phrase('admin.setting.set'), trim(self::cell($sources, self::REPOSITORY.'/'.$path, self::phrase('admin.sources.access'))->text()), 'a source takes credentials of its host');
            self::assertSame(self::phrase('admin.sources.down'), trim(self::cell($sources, self::REPOSITORY.'/'.$path, self::phrase('admin.sources.source'))->filter('.badge')->text()));
        }
        self::assertSame(self::phrase('admin.sources.down'), trim(self::cell($sources, Store::DEFAULT, self::phrase('admin.sources.source'))->filter('.badge')->text()));

        $this->post(self::SOURCE.$one->getId().'/drop');
        self::assertSame(
            [Store::DEFAULT, ...Sources::BASE, self::REPOSITORY.'/three', self::REPOSITORY.'/two'],
            self::sources($this->arrive(self::SOURCES)),
        );
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-US-0004')]
    public function testCredentialsOfSourceOpenedBeforeAnotherEditAreRefused(): void
    {
        $source = new ModuleSource(self::REPOSITORY.'/one');
        $this->em->persist($source);
        $this->em->flush();

        $this->assertStaleFormRefused(self::SOURCE.$source->getId().'/credentials', static fn (string $login): array => ['login' => $login, 'token' => ''], 'login');
    }

    private function connect(string $url): void
    {
        $dialog = $this->client->request('GET', self::SOURCE.'new');
        $this->client->submit($dialog->selectButton(self::phrase('admin.sources.add'))->form(['url' => $url]));
    }

    private function tree(?string $site = null): string
    {
        $this->tree = sys_get_temp_dir().'/adzercms-tree-'.bin2hex(random_bytes(4));
        null === $site ? (new Filesystem())->mkdir($this->tree) : (new Filesystem())->mirror($site, $this->tree);
        self::getContainer()->set(Tree::class, new Tree($this->tree, __DIR__.'/Fixture/prepare', __DIR__.'/Fixture/selection', __DIR__.'/Fixture/build', __DIR__.'/Fixture/adopt', ['true']));
        self::getContainer()->set(Handover::class, new Relayed(static fn (array $options): int => self::command('adzercms:modules')->execute($options)));

        return $this->tree;
    }

    private function repository(string $tree): string
    {
        file_put_contents($tree.'/.gitignore', "/.env.local\n/var/\n/vendor/\n/committed.env\n/built.env\n");
        file_put_contents($tree.'/.env.local', "APP_SECRET=kept\n");
        foreach ([['init', '--quiet'], ['config', 'user.name', 'Site'], ['config', 'user.email', 'site@acme.test'], ['config', 'core.hooksPath', __DIR__.'/Fixture/hooks'], ['add', '--all'], ['commit', '--quiet', '--message', 'Site']] as $arguments) {
            (new Process(['git', ...$arguments], $tree))->mustRun();
        }

        return $tree;
    }

    /** @return list<string> */
    private static function sources(Crawler $page): array
    {
        return $page->filter('#sources tbody tr td strong .clip')->each(static fn (Crawler $source): string => $source->attr('title') ?? trim($source->text()));
    }

    /** @return list<string> */
    private static function actions(Crawler $page, string $name): array
    {
        return self::buttons($page, $name)->each(static fn (Crawler $button): string => trim($button->text()));
    }

    /** @return list<?string> */
    private static function confirmations(Crawler $page, string $name): array
    {
        return self::buttons($page, $name)->each(static fn (Crawler $button): ?string => $button->attr('data-confirm'));
    }

    private function cookie(string $name): ?Cookie
    {
        return array_find($this->client->getResponse()->headers->getCookies(), static fn (Cookie $cookie): bool => $name === $cookie->getName());
    }

    private static function buttons(Crawler $page, string $name): Crawler
    {
        return self::extension($page, $name)->filter('td.row-actions button');
    }

    private static function extension(Crawler $page, string $name): Crawler
    {
        return $page->filter(\sprintf('tr[data-package="%s"]', $name));
    }

    /** @return list<string> */
    private static function packages(Crawler $page): array
    {
        return $page->filter('tr[data-package]')->each(static fn (Crawler $row): string => (string) $row->attr('data-package'));
    }

    /** @return list<string> */
    private static function cards(Crawler $listing): array
    {
        return $listing->filter('#rows tbody tr[data-href]')->each(static fn (Crawler $row): string => (string) $row->attr('data-href'));
    }
}
