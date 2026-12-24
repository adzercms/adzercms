<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Contracts\Module\Category;
use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Composer\Artifacts;
use AdzerCMS\Core\Composer\Repositories;
use AdzerCMS\Core\Composer\Source;
use AdzerCMS\Core\Module\Catalog;
use AdzerCMS\Core\Module\CatalogRow;
use AdzerCMS\Core\Module\Marks;
use AdzerCMS\Core\Module\ModuleAction;
use AdzerCMS\Core\Module\Operations;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Sources;
use AdzerCMS\Core\Module\Store;
use AdzerCMS\Core\Module\StoreImages;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Repository\ModuleOperationRepository;
use AdzerCMS\Core\Repository\ModuleSourceRepository;
use AdzerCMS\Core\Setting\Catalog as SettingCatalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Pictures;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;

final class CatalogTest extends SchemaTestCase
{
    use CatalogAnswers;
    use Pictures;

    private const SEARCH = 'https://packagist.example.test/search.json?q=%query%&type=%type%';
    private const PAGE = 'https://packagist.example.test/search.json?q=&type='.Registry::TYPE;
    private const OWN = 'https://repo.acme.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->answerCatalog();
        $this->offer('acme/till', '1.2.0', provide: ['adzercms/sms-implementation' => '1.0.0'], categories: ['messaging']);
        $this->offer('acme/kit', '2.0.0', 'library');
        $this->offer('acme/shop', '1.0.0');
    }

    /** @param array<string, array<string, mixed>> $pages */
    #[Group('ACMS-CORE-1119')]
    #[Group('ACMS-CORE-0931')]
    #[DataProvider('listings')]
    public function testJobTakesModulePackagesOfRepositoryListing(bool $search, array $pages): void
    {
        $this->listed(['acme/till', 'acme/kit', 'acme/shop']);
        if ($search) {
            $this->root = ['metadata-url' => '/p2/%package%.json', 'search' => self::SEARCH];
        }
        $this->pages = $pages;

        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]));
        self::assertSame([
            'acme/shop' => [CoreKind::Feature, '1.0.0', null, Repositories::PACKAGIST, [Category::Other]],
            'acme/till' => [CoreKind::Sms, '1.2.0', null, Repositories::PACKAGIST, [Category::Messaging]],
        ], self::offered());
    }

    /** @return iterable<string, array{bool, array<string, array<string, mixed>>}> */
    public static function listings(): iterable
    {
        yield 'search pages' => [true, [
            self::PAGE => ['results' => [['name' => 'acme/till'], ['name' => 'acme/kit']], 'next' => self::PAGE.'&page=2'],
            self::PAGE.'&page=2' => ['results' => [['name' => 'acme/shop']]],
        ]];
        yield 'available packages without search' => [false, []];
    }

    #[Group('ACMS-CORE-0934')]
    #[Group('ACMS-CORE-0937')]
    #[Group('ACMS-CORE-1120')]
    public function testUnlistedPackageLeavesCatalogAndUnavailableRepositoryKeepsHeldOnes(): void
    {
        self::mockTime('2026-10-20 12:00');
        $this->listed(['acme/till', 'acme/shop']);
        self::command('adzercms:modules')->execute([]);
        $this->listed(['acme/shop']);
        self::command('adzercms:modules')->execute([]);
        self::assertSame(['acme/shop', 'acme/till'], array_keys(self::offered()), 'the snapshot younger than a day stays');

        self::mockTime('2026-10-21 12:00');
        self::command('adzercms:modules')->execute([]);
        self::assertSame(['acme/shop'], array_keys(self::offered()));

        $this->root = null;
        self::mockTime('2026-10-22 12:00');
        $job = self::command('adzercms:modules');

        self::assertSame(Command::FAILURE, $job->execute([]));
        self::assertStringContainsString(Repositories::PACKAGIST, $job->getDisplay());
        self::assertSame(['acme/shop'], array_keys(self::offered()));

        $this->listed(['acme/till', 'acme/shop']);
        self::mockTime('2026-10-22 12:10');
        self::command('adzercms:modules')->execute([]);
        self::assertSame(['acme/shop'], array_keys(self::offered()), 'the snapshot with an unavailable repository waits for the retry age');

        self::mockTime('2026-10-22 12:15');
        self::command('adzercms:modules')->execute([]);
        self::assertSame(['acme/shop', 'acme/till'], array_keys(self::offered()), 'the snapshot with an unavailable repository is taken again before a day');
    }

    #[Group('ACMS-CORE-1282')]
    #[Group('ACMS-CORE-1296')]
    public function testComposerAsksSourceOnlyForPackagesOfItsList(): void
    {
        $this->root = ['metadata-url' => '/p2/%package%.json'];
        $catalog = self::service(Catalog::class);
        $entries = ['empty list' => array_values($catalog->entries())];

        $this->collection['available-packages'] = ['acme/paid'];
        $this->collection['available-package-patterns'] = ['acme/kit-*'];
        $entries['list'] = array_values($catalog->entries());

        self::command('adzercms:modules')->execute([]);
        $this->unavailable = [Opotopo::COLLECTION];
        $entries['list of the snapshot'] = array_values($catalog->entries());

        $packagist = ['type' => 'composer', 'url' => Repositories::PACKAGIST];
        $listed = [['type' => 'composer', 'url' => Opotopo::COLLECTION, 'only' => ['acme/paid', 'acme/kit-*']], $packagist];
        self::assertSame(['empty list' => [$packagist], 'list' => $listed, 'list of the snapshot' => $listed], $entries);
    }

    #[Group('ACMS-CORE-0934')]
    public function testSnapshotIsTakenAgainOnceInstalledModulesChange(): void
    {
        $this->listed(['acme/shop']);
        self::command('adzercms:modules')->execute([]);
        $this->listed(['acme/till', 'acme/shop']);
        $installed = InstalledVersions::getAllRawData()[0];
        $changed = $installed;
        $changed['versions']['acme/kit'] = ['pretty_version' => '2.0.0', 'version' => '2.0.0.0', 'reference' => self::commit('acme/kit', '2.0.0'), 'type' => Registry::TYPE, 'install_path' => __DIR__, 'aliases' => [], 'dev_requirement' => false];

        InstalledVersions::reload($changed);
        try {
            self::command('adzercms:modules')->execute([]);
        } finally {
            InstalledVersions::reload($installed);
        }

        self::assertSame(['acme/shop', 'acme/till'], array_keys(self::offered()));
    }

    #[Group('ACMS-CORE-1118')]
    #[DataProvider('refusals')]
    public function testTemporaryRefusalIsAskedAgainAtOnce(int $refused, int $outcome): void
    {
        $this->listed(['acme/shop']);
        $this->refused = $refused;

        self::assertSame($outcome, self::command('adzercms:modules')->execute([]));
    }

    /** @return iterable<string, array{int, int}> */
    public static function refusals(): iterable
    {
        yield 'refusals within the retries' => [Repositories::RETRIES, Command::SUCCESS];
        yield 'refusals beyond the retries' => [Repositories::RETRIES + 1, Command::FAILURE];
    }

    #[Group('ACMS-CORE-1121')]
    public function testInstalledModuleGoesWithItsVersionBesideOfferedOne(): void
    {
        $this->listed(['adzercms/admin']);
        $this->offer('adzercms/admin', '9.0.0', provide: ['adzercms/admin-implementation' => '9.0.0']);
        self::command('adzercms:modules')->execute([]);

        $rows = self::service(Catalog::class)->rows()['rows'];
        $admin = array_values(array_filter($rows, static fn (CatalogRow $row): bool => 'adzercms/admin' === $row->name))[0] ?? self::fail('the installed module is not in the catalog');
        $theme = array_values(array_filter($rows, static fn (CatalogRow $row): bool => 'adzercms/theme' === $row->name))[0] ?? self::fail('an installed module outside the snapshot is not in the catalog');

        self::assertSame([CoreKind::Admin, '9.0.0', Repositories::PACKAGIST], [$admin->kind, $admin->version, $admin->repository]);
        self::assertNotNull($admin->installed);
        self::assertSame([CoreKind::Theme, null, null], [$theme->kind, $theme->version, $theme->repository]);
        self::assertNotNull($theme->installed);
        self::assertNotSame('', $theme->package->description->source);
        self::assertArrayHasKey('ru', $theme->package->description->translations);
    }

    #[Group('ACMS-CORE-0998')]
    #[Group('ACMS-CORE-0999')]
    #[Group('ACMS-CORE-1055')]
    public function testExtensionCatalogGivesRowsTypeDemoAndOrderAndKindTypesTheRest(): void
    {
        $this->listed(['acme/till', 'acme/shop', 'acme/look', 'acme/site', 'acme/zeta']);
        $this->offer('acme/look', '1.0.0', provide: ['adzercms/theme-implementation' => '1.0.0']);
        $this->offer('acme/site', '1.0.0');
        $this->offer('acme/zeta', '1.0.0');
        $this->stores[Store::DEFAULT] = [
            ['name' => 'acme/site', 'type' => ExtensionType::Template->value, 'demo' => 'https://site.example.test'],
            ['name' => 'acme/ghost', 'type' => ExtensionType::App->value],
            ['name' => 'acme/shop', 'type' => 'unknown', 'demo' => 'ftp://shop.example.test'],
        ];

        self::command('adzercms:modules')->execute([]);
        $typed = [];
        foreach (self::service(Catalog::class)->rows()['rows'] as $row) {
            if (str_starts_with($row->name, 'acme/')) {
                $typed[$row->name] = [$row->type, $row->demo];
            }
        }

        self::assertSame([
            'acme/site' => [ExtensionType::Template, 'https://site.example.test'],
            'acme/shop' => [ExtensionType::Module, null],
            'acme/look' => [ExtensionType::Theme, null],
            'acme/till' => [ExtensionType::Integration, null],
            'acme/zeta' => [ExtensionType::Module, null],
        ], $typed);
    }

    #[Group('ACMS-CORE-0998')]
    #[Group('ACMS-CORE-1120')]
    public function testExtensionCatalogIsAskedConditionallyAndUnavailableOneKeepsEntriesOfItsAddress(): void
    {
        $other = 'https://store.acme.test/store.json';
        self::mockTime('2026-10-20 12:00');
        $this->listed(['acme/shop']);
        $this->stores[Store::DEFAULT] = [['name' => 'acme/shop', 'type' => ExtensionType::Template->value]];
        self::command('adzercms:modules')->execute([]);

        self::mockTime('2026-10-21 12:00');
        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]));
        self::assertSame([Store::DEFAULT], $this->unchanged, 'the unchanged document answers the conditional request');
        self::assertSame(ExtensionType::Template, self::type('acme/shop'));

        $this->stores[Store::DEFAULT] = null;
        self::mockTime('2026-10-22 12:00');
        $job = self::command('adzercms:modules');
        self::assertSame(Command::FAILURE, $job->execute([]));
        self::assertStringContainsString(Store::DEFAULT, $job->getDisplay());
        self::assertContains(Store::DEFAULT, self::service(Catalog::class)->rows()['down']);
        self::assertSame(ExtensionType::Template, self::type('acme/shop'), 'an unavailable catalog keeps its entries');

        $field = self::service(SettingCatalog::class)->fields()[Store::NAME];
        $settings = self::service(Settings::class);
        $this->stores[$other] = null;
        self::assertNull($settings->save($field, $other));
        $this->em->flush();
        self::mockTime('2026-10-22 12:01');
        self::command('adzercms:modules')->execute([]);
        self::assertSame(ExtensionType::Module, self::type('acme/shop'), 'a new address takes a new snapshot without entries of another address');

        $this->stores[$other] = [['name' => 'acme/shop', 'type' => ExtensionType::App->value]];
        self::mockTime('2026-10-22 12:16');
        self::command('adzercms:modules')->execute([]);
        self::assertSame(ExtensionType::App, self::type('acme/shop'));
    }

    #[Group('ACMS-CORE-1056')]
    #[Group('ACMS-CORE-1146')]
    #[Group('ACMS-CORE-1167')]
    public function testImagesOfEntryAreCopiedOnceAskedAgainWhenMissedAndDroppedOutOfSnapshot(): void
    {
        $picture = self::dot();
        $cover = 'https://93.184.216.34/cover.png';
        $missed = 'https://93.184.216.34/missed.png';
        $text = 'https://93.184.216.34/text.png';
        $private = 'https://127.0.0.1/private.png';
        $stored = self::service(StoreImages::class);
        self::mockTime('2026-10-20 12:00');
        $this->listed(['acme/shop']);
        $this->pictures = [$cover => $picture, $missed => null, $text => 'not an image', $private => $picture];
        $this->stores[Store::DEFAULT] = [['name' => 'acme/shop', 'images' => [$cover, $missed, $text, $private, 'ftp://93.184.216.34/ftp.png']]];

        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]));
        self::assertSame([$cover, $missed, $text], $this->pictured, 'a private address is not asked');
        $first = self::service(Catalog::class)->row('acme/shop')->images ?? [];
        self::assertCount(1, $first, 'only a picture that came and is an image is kept');
        self::assertNotNull($stored->path($first[0]));

        $this->pictures[$missed] = $picture;
        $this->pictured = [];
        self::mockTime('2026-10-21 12:00');
        self::command('adzercms:modules')->execute([]);
        self::assertSame([], $this->unchanged, 'a snapshot with a missed copy asks the document again');
        self::assertSame([$missed, $text], $this->pictured, 'a copy goes once, a missed one is asked again');
        $second = self::service(Catalog::class)->row('acme/shop')->images ?? [];
        self::assertCount(2, $second);
        self::assertSame($first[0], $second[0]);

        $this->stores[Store::DEFAULT] = [['name' => 'acme/shop', 'images' => [$missed]]];
        self::mockTime('2026-10-22 12:00');
        self::command('adzercms:modules')->execute([]);
        self::assertSame([$second[1]], self::service(Catalog::class)->row('acme/shop')->images ?? []);
        self::assertNull($stored->path($first[0]), 'a copy out of the snapshot is dropped');
    }

    #[Group('ACMS-CORE-1122')]
    #[DataProvider('updates')]
    public function testInstalledBranchIsUpdatedByAnotherCommitOfItsBranchOnly(bool $branch, bool $same, bool $updatable): void
    {
        $this->listed(['adzercms/admin']);
        $branch
            ? $this->branch('adzercms/admin', '1.0.x-dev', $same ? InstalledVersions::getReference('adzercms/admin') : null)
            : $this->offer('adzercms/admin', '9.0.0', provide: ['adzercms/admin-implementation' => '9.0.0']);
        self::command('adzercms:modules')->execute([]);

        $admin = array_values(array_filter(self::service(Catalog::class)->rows()['rows'], static fn (CatalogRow $row): bool => 'adzercms/admin' === $row->name))[0] ?? self::fail('the installed module is not in the catalog');

        self::assertSame($updatable, $admin->updatable);
    }

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function updates(): iterable
    {
        yield 'another commit of the branch' => [true, false, true];
        yield 'the installed commit of the branch' => [true, true, false];
        yield 'a stable version against the branch' => [false, false, false];
    }

    #[Group('ACMS-CORE-1252')]
    public function testEveryInstalledEngineRowIsUpdatedOnceEnginePackageOutsideModulesLags(): void
    {
        $this->listed(['adzercms/admin', 'adzercms/core']);
        $this->branch('adzercms/admin', '1.0.x-dev', InstalledVersions::getReference('adzercms/admin'));
        $this->branch('adzercms/core', '1.0.x-dev', type: 'library');
        self::command('adzercms:modules')->execute([]);

        $rows = array_column(self::service(Catalog::class)->rows()['rows'], null, 'name');
        self::assertArrayNotHasKey('adzercms/core', $rows, 'a package outside modules is not a row of the catalog');
        foreach (['adzercms/admin', 'adzercms/theme'] as $name) {
            $row = $rows[$name] ?? self::fail(\sprintf('the installed module %s is not in the catalog', $name));
            self::assertSame([false, true], [$row->newer, $row->updatable], $name);
            self::assertContains(ModuleAction::Update, self::service(Operations::class)->actions($row), $name);
        }
    }

    /** @param list<string> $unavailable */
    #[Group('ACMS-CORE-1256')]
    #[Group('ACMS-CORE-1295')]
    #[DataProvider('orders')]
    public function testJobOrdersOperationByCatalogTakenAnew(ModuleAction $action, string $package, bool $newer, array $unavailable, bool $filed, ?string $refusal): void
    {
        self::getContainer()->set(Tree::class, new Tree('/'));
        $this->host(self::OWN, 'acme/own', '1.0.0');
        self::assertNull(self::service(Sources::class)->add(self::OWN));
        $this->listed(['adzercms/admin']);
        $this->branch('adzercms/admin', '1.0.x-dev', $newer ? null : InstalledVersions::getReference('adzercms/admin'));
        $this->registry = null;
        $this->unavailable = $unavailable;

        $outcome = self::service(Operations::class)->order($package, $action);

        self::assertSame($filed ? $outcome : null, self::service(ModuleOperationRepository::class)->open($package));
        self::assertSame($refusal, $outcome instanceof Refusal ? self::phrase($outcome->reason) : null);
    }

    /** @return iterable<string, array{ModuleAction, string, bool, list<string>, bool, ?string}> */
    public static function orders(): iterable
    {
        yield 'version is newer' => [ModuleAction::Update, 'adzercms/admin', true, [], true, null];
        yield 'nothing is newer' => [ModuleAction::Update, 'adzercms/admin', false, [], false, null];
        yield 'nothing is newer, a source is unavailable' => [ModuleAction::Update, 'adzercms/admin', false, [self::OWN], false, 'The module source does not answer: '.self::OWN];
        yield 'package is offered' => [ModuleAction::Install, 'acme/own', false, [], true, null];
        yield 'package is installed, its module is not selected' => [ModuleAction::Install, 'adzercms/sms-pilot', false, [], true, null];
        yield 'source of the package is unavailable' => [ModuleAction::Install, 'acme/own', false, [self::OWN], false, 'The module source does not answer: '.self::OWN];
    }

    /** @param list<string>|string $providers */
    #[Group('ACMS-CORE-1353')]
    #[DataProvider('presses')]
    public function testInstallTakesTheOnlyOfferedModuleOfARequiredKind(int $offered, array|string $providers): void
    {
        self::getContainer()->set(Tree::class, new Tree('/'));
        $presses = array_map(static fn (int $number): string => 'acme/press-'.$number, range(1, $offered));
        foreach ($presses as $press) {
            $this->offer($press, '1.0.0', provide: ['adzercms/press-implementation' => '1.0.0']);
        }
        $this->offer('acme/bill', '1.0.0');
        $this->needs('acme/bill', 'acme/shop', 'adzercms/press-implementation');
        $this->listed(['acme/bill', 'acme/shop', ...$presses]);
        self::command('adzercms:modules')->execute([]);
        $operations = self::service(Operations::class);

        $found = $operations->providers('acme/bill');
        $refusal = $operations->refusal('acme/bill', ModuleAction::Install);

        self::assertSame($providers, $found instanceof Refusal ? self::phrase($found->reason) : array_column($found, 'name'));
        self::assertSame(\is_string($providers) ? $providers : null, null === $refusal ? null : self::phrase($refusal->reason));
    }

    /** @return iterable<string, array{positive-int, list<string>|string}> */
    public static function presses(): iterable
    {
        yield 'the only one goes with the package' => [1, ['acme/press-1']];
        yield 'the owner chooses of several' => [2, 'The module acme/bill needs one of the modules: acme/press-1, acme/press-2'];
    }

    #[Group('ACMS-CORE-0960')]
    #[Group('ACMS-CORE-1120')]
    public function testMarkGoesToVersionWhoseCommitPassedAndOutlivesUnavailableRegistry(): void
    {
        self::mockTime('2026-10-20 12:00');
        $this->listed(['acme/till', 'acme/shop']);
        self::assertNull(self::service(Artifacts::class)->upload($this->archive(['composer.json' => json_encode(self::manifest('acme/kept', '1.0.0'), \JSON_THROW_ON_ERROR)])));
        $this->mark('acme/shop', self::commit('acme/shop', '1.0.0'));
        $this->mark('acme/till', self::commit('acme/till', '1.1.0'));
        $this->mark('acme/till', self::commit('acme/till', '1.2.0'), 'phpstan');
        $this->mark('acme/kept', self::commit('acme/kept', '1.0.0'));
        $this->mark('adzercms/admin', InstalledVersions::getReference('adzercms/admin') ?? self::fail('the installed module has no commit'));
        $marked = ['acme/kept' => [false, false], 'acme/shop' => [true, false], 'acme/till' => [false, false], 'adzercms/admin' => [false, true]];

        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]));
        self::assertSame($marked, self::marks());

        $this->registry = null;
        self::mockTime('2026-10-21 12:00');
        $job = self::command('adzercms:modules');

        self::assertSame(Command::FAILURE, $job->execute([]));
        self::assertStringContainsString(Marks::REGISTRY, $job->getDisplay());
        self::assertSame($marked, self::marks(), 'an unavailable registry keeps the held marks');
    }

    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-0944')]
    #[Group('ACMS-CORE-0934')]
    #[DataProvider('grants')]
    public function testOwnSourceGoesBeforeBaseRepositoriesWithItsCredentialsOnItsHostOnly(string $login, string $authorization): void
    {
        self::mockTime('2026-10-20 12:00');
        $this->listed(['acme/shop']);
        self::command('adzercms:modules')->execute([]);
        $this->host(self::OWN, 'acme/shop', '3.0.0');
        $this->host(self::OWN, 'acme/vault', '1.0.0');
        $sources = self::service(Sources::class);
        self::assertNull($sources->add(self::OWN.'/'));
        $sources->grant(self::service(ModuleSourceRepository::class)->findOneBy(['url' => self::OWN]) ?? self::fail('the source is not kept'), $login, 'secret');

        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]), 'a change of sources retakes the snapshot younger than a day');
        self::assertSame([
            'acme/shop' => [CoreKind::Feature, '3.0.0', null, self::OWN, [Category::Other]],
            'acme/vault' => [CoreKind::Feature, '1.0.0', null, self::OWN, [Category::Other]],
        ], self::offered());
        self::assertSame([Source::origin(Marks::REGISTRY) => null, Source::origin(Opotopo::COLLECTION) => null, Source::origin(Repositories::PACKAGIST) => null, Source::origin(Store::DEFAULT) => null, Source::origin(self::OWN) => $authorization], $this->authorized);
    }

    /** @return iterable<string, array{string, string}> */
    public static function grants(): iterable
    {
        yield 'token' => ['', 'Authorization: Bearer secret'];
        yield 'login and token' => ['acme', 'Authorization: Basic '.base64_encode('acme:secret')];
    }

    /** @param array<string, list<string>> $listing */
    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-0931')]
    #[DataProvider('collections')]
    public function testCollectionGoesBeforePackagistDecidingOnlyPackagesOfItsListing(array $listing): void
    {
        $this->listed(['acme/till', 'acme/shop']);
        $this->collection = $listing;
        $this->sell('acme/till', '2.0.0');
        $this->sell('acme/shop', '9.0.0');

        self::assertSame(Command::SUCCESS, self::command('adzercms:modules')->execute([]));
        self::assertSame([
            'acme/shop' => [CoreKind::Feature, '1.0.0', null, Repositories::PACKAGIST, [Category::Other]],
            'acme/till' => [CoreKind::Feature, '2.0.0', null, Opotopo::COLLECTION, [Category::Other]],
        ], self::offered());
    }

    /** @return iterable<string, array{array<string, list<string>>}> */
    public static function collections(): iterable
    {
        yield 'listed names' => [['available-packages' => ['acme/till']]];
        yield 'listed patterns' => [['available-package-patterns' => ['acme/t*']]];
    }

    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-1119')]
    public function testZipPackageGoesBeforeRepositoriesWithItsHighestVersion(): void
    {
        $this->listed(['acme/shop']);
        foreach (['1.2.0', '1.10.0'] as $version) {
            self::assertNull(self::service(Artifacts::class)->upload($this->archive(['composer.json' => json_encode(self::manifest('acme/shop', $version), \JSON_THROW_ON_ERROR)])));
        }

        self::command('adzercms:modules')->execute([]);

        self::assertSame(['acme/shop' => [CoreKind::Feature, '1.10.0', null, Artifacts::REPOSITORY, [Category::Other]]], self::offered());
    }

    /**
     * @param array<string, string>                    $entries
     * @param array{string, array<string, mixed>}|null $refusal
     */
    #[Group('ACMS-CORE-0945')]
    #[DataProvider('archives')]
    public function testZipUploadTakesComposerManifestOfStableVersionOnce(array $entries, ?array $refusal): void
    {
        $artifacts = self::service(Artifacts::class);
        self::assertNull($artifacts->upload($this->archive(['composer.json' => json_encode(self::manifest('acme/held', '1.0.0'), \JSON_THROW_ON_ERROR)])));

        $answer = $artifacts->upload($this->archive($entries));

        self::assertSame(null === $refusal ? null : self::phrase(...$refusal), null === $answer ? null : self::phrase($answer->reason));
        self::assertSame(null === $refusal ? ['acme/held', 'acme/shop'] : ['acme/held'], array_column($artifacts->archives(), 'name'));
    }

    /** @return iterable<string, array{array<string, string>, array{string, array<string, mixed>}|null}> */
    public static function archives(): iterable
    {
        $manifest = static fn (string $name, string $version): string => json_encode(self::manifest($name, $version), \JSON_THROW_ON_ERROR);

        yield 'manifest at the root' => [['composer.json' => $manifest('acme/shop', 'v1.0.0')], null];
        yield 'manifest in the only top-level folder' => [['shop-1.0.0/composer.json' => $manifest('acme/shop', '1.0.0'), 'shop-1.0.0/src/Shop.php' => '<?php'], null];
        yield 'manifest beside a second top-level folder' => [['shop/composer.json' => $manifest('acme/shop', '1.0.0'), 'docs/README.md' => ''], ['core.module.zip.unreadable', []]];
        yield 'unstable version' => [['composer.json' => $manifest('acme/shop', '1.0.0-beta1')], ['core.module.zip.manifest', []]];
        yield 'name outside Composer rules' => [['composer.json' => $manifest('Acme/Shop', '1.0.0')], ['core.module.zip.manifest', []]];
        yield 'uploaded version' => [['composer.json' => $manifest('acme/held', '1.0')], ['core.module.zip.taken', ['package' => 'acme/held', 'version' => '1.0']]];
    }

    /** @return array<string, array{mixed, ?string, ?string, ?string, list<Category>}> */
    private static function offered(): array
    {
        $offered = [];
        foreach (self::service(Catalog::class)->rows()['rows'] as $row) {
            if (str_starts_with($row->name, 'acme/')) {
                $offered[$row->name] = [$row->kind, $row->version, $row->installed, $row->repository, $row->package->categories];
            }
        }

        return $offered;
    }

    private static function type(string $name): ExtensionType
    {
        return (self::service(Catalog::class)->row($name) ?? self::fail('the package is not in the catalog'))->type;
    }

    /** @return array<string, array{bool, bool}> */
    private static function marks(): array
    {
        $marks = [];
        foreach (self::service(Catalog::class)->rows()['rows'] as $row) {
            if (str_starts_with($row->name, 'acme/') || 'adzercms/admin' === $row->name) {
                $marks[$row->name] = [$row->verified, $row->installedVerified];
            }
        }
        ksort($marks);

        return $marks;
    }
}
