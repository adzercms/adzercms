<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Opotopo\Changes;
use AdzerCMS\Opotopo\GitDigest;
use AdzerCMS\Opotopo\ItemDigest;
use AdzerCMS\Opotopo\ItemRegistry;
use AdzerCMS\Opotopo\OpotopoSettings;
use AdzerCMS\Opotopo\Tests\Fixture\ShelfCatalog;
use AdzerCMS\Support\DigestLine;
use Opotopo\SellerApi\Sync\ItemState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

use function Symfony\Component\Translation\t;

final class ExportTest extends SchemaTestCase
{
    use Accounts;
    use Marketplace;

    private const CATEGORY = '0199a000-0000-7000-8000-00000000c001';
    private const DROPPED = '0199a000-0000-7000-8000-00000000d004';
    private const TAKEN = '0199a000-0000-7000-8000-00000000d002';
    private const REPOSITORY = 'https://git.example.test/acme/shop.git';
    private const SETTINGS = '/admin/settings/modules/opotopo';

    protected function setUp(): void
    {
        parent::setUp();
        self::shelf()->rows = [];
        $this->connect();
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0004')]
    #[Group('ACMS-OTO-0006')]
    public function testNewChangedAndDroppedItemsReachMarketplaceByScheduledJob(): void
    {
        (new Filesystem())->dumpFile(self::parameter('adzercms.files_dir').'/shelf/a.png', self::dot());
        self::shelf()->rows = [
            'a' => ['sku' => 'A-1', 'title' => 'Shop module', 'price' => '1500.00', 'category' => self::CATEGORY, 'cover' => 'shelf/a.png'],
            'b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY],
            'c' => ['sku' => 'C-3', 'title' => 'Forum module', 'price' => '0', 'category' => self::CATEGORY],
        ];

        $job = self::command('adzercms:opotopo');
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());

        self::assertSame('created 3, updated 0, unchanged 0, archived 0', trim($job->getDisplay()));
        self::assertSame([self::KEY], array_unique(array_column($this->synced, 'key')));
        $sent = $this->synced[0]['body'];
        self::assertSame([self::ORGANIZATION, true], [$sent['organizationId'] ?? null, $sent['publish'] ?? null]);
        self::assertSame(['A-1', 'B-2', 'C-3'], array_column(self::items($sent), 'sku'));
        self::assertSame([1500, 'image/png', self::dot()], [self::items($sent)[0]['price'], $this->uploads[0]['type'], $this->uploads[0]['content']]);
        self::assertSame([$this->uploads[0]['request']['fileId']], self::items($sent)[0]['imageFileIds']);

        unset(self::shelf()->rows['a']);
        self::shelf()->rows['b']['title'] = 'Blog module 2';
        $job = self::command('adzercms:opotopo');

        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
        self::assertSame('created 0, updated 1, unchanged 1, archived 1', trim($job->getDisplay()));
        self::assertSame(['B-2'], array_column(self::items($this->synced[1]['body']), 'sku'));
        self::assertSame([$this->ads['A-1']], $this->archived);
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0019')]
    #[Group('ACMS-OTO-0020')]
    public function testNotedItemsGoBeforeTheFullExportOnceTheMarketplaceAnswers(): void
    {
        self::mockTime();
        self::shelf()->rows = array_map(
            static fn (string $sku): array => ['sku' => $sku, 'title' => 'Module', 'price' => '900.00', 'category' => self::CATEGORY],
            ['a' => 'A-1', 'b' => 'B-2', 'c' => 'C-3', 'd' => 'D-4'],
        );
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        self::shelf()->rows['a']['title'] = 'Shop module';
        self::shelf()->rows['c']['title'] = 'Forum module';
        unset(self::shelf()->rows['b'], self::shelf()->rows['d']);
        $changes = self::service(Changes::class);
        $changes->note(ShelfCatalog::NAME, ['a', 'b']);
        $changes->note(ShelfCatalog::NAME, ['a']);
        $changes->note('gone', ['a']);

        $this->down = true;
        self::assertSame(Command::FAILURE, self::command('adzercms:opotopo-changes')->execute([]));

        $this->down = false;
        $job = self::command('adzercms:opotopo-changes');
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
        self::assertSame('created 0, updated 1, unchanged 0, archived 1', trim($job->getDisplay()));
        self::assertSame(['A-1'], array_column(self::items($this->synced[1]['body']), 'sku'));
        self::assertSame([$this->ads['B-2']], $this->archived);
        self::assertFalse($changes->pending());

        $this->unconfigure(OpotopoSettings::KEY);
        $changes->note(ShelfCatalog::NAME, ['c']);
        $this->connect();
        self::assertFalse($changes->pending(), 'a site without the key keeps no changes');
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0011')]
    public function testListingsOfGoneCatalogAreArchivedExceptItemsTakenByAnotherCatalog(): void
    {
        $this->ads['B-2'] = self::TAKEN;
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        $items = self::service(ItemRegistry::class);
        $items->load('gone');
        $items->save('gone', new ItemState('b', 'B-2', self::TAKEN, 'sent', null, null, null));
        $items->save('gone', new ItemState('d', 'D-4', self::DROPPED, 'sent', null, null, null));

        $job = self::command('adzercms:opotopo');

        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
        self::assertSame('created 0, updated 1, unchanged 0, archived 2', trim($job->getDisplay()));
        self::assertSame([self::DROPPED], $this->archived);
        self::assertSame([ShelfCatalog::NAME], $items->catalogs());
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0012')]
    #[TestWith([OpotopoSettings::KEY, 'other-key'])]
    #[TestWith([OpotopoSettings::ORGANIZATION, '0199a000-0000-7000-8000-00000000a002'])]
    #[TestWith([OpotopoSettings::PUBLISH, '0'])]
    public function testUnchangedItemsGoAgainOnceSellerOrPublicationChanges(string $setting, string $value): void
    {
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        $this->configure([$setting => $value]);
        $job = self::command('adzercms:opotopo');

        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
        self::assertSame('created 0, updated 1, unchanged 0, archived 0', trim($job->getDisplay()));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0008')]
    #[Group('ACMS-OTO-0027')]
    public function testRefusedItemStaysOnTheSettingsPageAndInTheStaffDigestUntilSentSuccessfully(): void
    {
        $this->admin();
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        $this->refusals['B-2'] = ['error' => 'VALIDATION_ERROR', 'errorDetails' => ['title' => 'REQUIRED'], 'errorText' => 'The title is empty'];

        $job = self::command('adzercms:opotopo');
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());

        self::assertStringContainsString('refused shelf B-2: VALIDATION_ERROR {"title":"REQUIRED"}', $job->getDisplay());
        $line = self::phrase('opotopo.digest.line', ['name' => 'B-2', 'sku' => 'B-2', 'reason' => 'The title is empty']);
        self::assertContains($line, self::digest());
        self::assertSame(['B-2', 'The title is empty'], $this->client->request('GET', self::SETTINGS)->filter('#refused td')->each(static fn (Crawler $cell): string => $cell->text()));

        $this->refusals = [];
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        self::assertCount(2, $this->synced);
        self::assertNotContains($line, self::digest());
        self::assertCount(0, $this->client->request('GET', self::SETTINGS)->filter('#refused'));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0031')]
    public function testListedItemStaysOnTheSettingsPageWithItsRemarksUntilTheMarketplaceTakesAllOfIt(): void
    {
        $this->admin();
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        $this->remarks['B-2'] = ['unknownBrand' => 'Acme', 'unknownAttributes' => ['Color', 'Size'], 'unsupportedModel3dUrl' => 'https://shop.example.test/b.glb'];

        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        self::assertCount(1, $this->synced);
        self::assertSame([
            'B-2',
            self::phrase('opotopo.remarked.brand', ['brand' => 'Acme']),
            self::phrase('opotopo.remarked.attributes', ['attributes' => 'Color, Size']),
            self::phrase('opotopo.remarked.model'),
        ], $this->client->request('GET', self::SETTINGS)->filter('#remarked .clip')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertSame([], self::digest());

        $this->remarks = [];
        self::shelf()->rows['b']['title'] = 'Blog module 2';
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        self::assertCount(0, $this->client->request('GET', self::SETTINGS)->filter('#remarked'));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0008')]
    #[Group('ACMS-OTO-0009')]
    public function testItemWithPackageShowsItsRepositoryKeysAndRefusalsUntilItGoesWithoutThePackage(): void
    {
        $this->admin();
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));
        $this->denied = [self::AD.$this->ads['B-2']];
        self::shelf()->rows = ['p' => ['sku' => 'P-1', 'title' => 'Shop module', 'price' => '1500.00', 'category' => self::CATEGORY,
            'manager' => 'COMPOSER', 'package' => 'acme/shop', 'git' => self::REPOSITORY]];
        $this->gitSources['P-1'] = [
            'repositoryUrl' => self::REPOSITORY,
            'deployPublicKey' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5 opotopo',
            'webhookUrl' => 'https://opotopo.example.test/hooks/git/secret',
            'syncRequested' => false,
            'failure' => ['code' => 'GIT_UNAVAILABLE', 'details' => ['reason' => 'Permission denied (publickey)']],
            'tagFailures' => [['tag' => 'v1.0.0', 'commit' => 'abc1234', 'failure' => ['code' => 'VERSION_TAKEN', 'details' => []]]],
        ];

        self::assertSame(Command::FAILURE, self::command('adzercms:opotopo')->execute([]), 'the run breaks off after the answer about the item');

        $this->denied = [];
        $listed = $this->client->request('GET', self::SETTINGS)->filter('#sources td input')->each(static fn (Crawler $field): string => (string) $field->attr('value'));
        self::assertSame([$this->gitSources['P-1']['deployPublicKey'], $this->gitSources['P-1']['webhookUrl']], $listed);
        $refusals = self::service(GitDigest::class)->lines();
        $page = 'http://localhost'.self::SETTINGS.'#sources';
        self::assertEquals([
            new DigestLine(t('opotopo.digest.git.fetch', ['catalog' => ShelfCatalog::NAME, 'sku' => 'P-1', 'repository' => self::REPOSITORY, 'tag' => null, 'commit' => null, 'error' => 'GIT_UNAVAILABLE', 'details' => '{"reason":"Permission denied (publickey)"}']), $page),
            new DigestLine(t('opotopo.digest.git.tag', ['catalog' => ShelfCatalog::NAME, 'sku' => 'P-1', 'repository' => self::REPOSITORY, 'tag' => 'v1.0.0', 'commit' => 'abc1234', 'error' => 'VERSION_TAKEN', 'details' => '[]']), $page),
        ], $refusals);

        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));
        self::assertEquals($refusals, self::service(GitDigest::class)->lines(), 'an unchanged item keeps the last answer');

        unset(self::shelf()->rows['p']['git']);
        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        self::assertSame([], self::service(GitDigest::class)->lines());
        self::assertCount(0, $this->client->request('GET', self::SETTINGS)->filter('#sources'));
    }

    #[Group('ACMS-OTO-0002')]
    #[Group('ACMS-OTO-0006')]
    #[Group('ACMS-CORE-1239')]
    #[DataProvider('refusals')]
    public function testJobSucceedsWithoutConnectionAndRefusesUnknownCatalogOrUnavailableMarketplace(string $case, int $code, string $said): void
    {
        self::shelf()->rows = ['b' => ['sku' => 'B-2', 'title' => 'Blog module', 'price' => '900.00', 'category' => self::CATEGORY]];
        self::mockTime();
        match ($case) {
            'key' => $this->unconfigure(OpotopoSettings::KEY),
            'down' => $this->down = true,
            default => null,
        };

        $job = self::command('adzercms:opotopo');

        self::assertSame($code, $job->execute('catalog' === $case ? ['--catalog' => 'missing'] : []));
        self::assertStringContainsString($said, $job->getDisplay());
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function refusals(): iterable
    {
        yield 'without key' => ['key', Command::SUCCESS, 'not configured'];
        yield 'unknown catalog' => ['catalog', Command::FAILURE, 'unknown catalog missing, catalogs: shelf'];
        yield 'marketplace unavailable after retries' => ['down', Command::FAILURE, 'OPOTOPO unavailable: 503'];
    }

    private static function shelf(): ShelfCatalog
    {
        return self::service(ShelfCatalog::class);
    }

    /** @return list<string> */
    private static function digest(): array
    {
        return array_map(static fn (DigestLine $line): string => self::phrase($line->text), self::service(ItemDigest::class)->lines());
    }
}
