<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Tests;

use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Account\UserRemoval;
use AdzerCMS\Core\Attachment\StaleFiles;
use AdzerCMS\Core\Moderation\Decided;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Moderation\Moderation;
use AdzerCMS\Core\Photo\SentPhotos;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Extensions\Entity\Extension;
use AdzerCMS\Extensions\ExtensionImages;
use AdzerCMS\Extensions\ExtensionState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CatalogAdminTest extends CatalogTestCase
{
    use Configuration;
    use Delivery;
    use Queries;

    private const LIST = '/admin/extensions';

    protected function setUp(): void
    {
        parent::setUp();
        $this->operate();
    }

    #[Group('ACMS-EXT-0001')]
    #[Group('ACMS-EXT-0002')]
    #[Group('ACMS-US-0035')]
    public function testOperatorAddsEditsAndDropsEntry(): void
    {
        $dialog = $this->client->request('GET', self::LIST.'/new');
        self::assertSame(array_map(static fn (ExtensionType $type): string => $type->value, ExtensionType::cases()),
            $dialog->filter('select[name="type"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));

        $this->post(self::LIST.'/new', ['name' => 'Acme/Shop', 'type' => 'theme', 'price' => '1 500,50', 'demo' => 'https://shop.example.test']);
        self::assertResponseHeaderSame('HX-Redirect', self::LIST);

        $entry = self::extensions()->named('acme/shop') ?? self::fail('the entry is not in the catalog');
        self::assertSame(ExtensionType::Theme, $entry->getType());
        self::assertSame('1500.50', $entry->getPrice());
        self::assertSame('https://shop.example.test', $entry->getDemo());

        $this->edit(self::LIST.'/'.$entry->getId(), ['name' => 'acme/shop', 'type' => 'module', 'price' => '', 'demo' => '']);
        $entry = $this->reread($entry);
        self::assertSame(ExtensionType::Module, $entry->getType());
        self::assertNull($entry->getPrice());
        self::assertNull($entry->getDemo());

        $listing = $this->fragment(self::LIST);
        self::assertSame(self::phrase('extensions.free'), trim(self::cell($listing, 'acme/shop', self::phrase('extensions.column.price'))->text()));

        $this->post(self::LIST.'/'.$entry->getId().'/drop');
        self::assertResponseRedirects(self::LIST);
        self::assertNull(self::extensions()->named('acme/shop'));
    }

    /** @param array<string, string> $fields */
    #[Group('ACMS-EXT-0001')]
    #[Group('ACMS-US-0035')]
    #[DataProvider('refused')]
    public function testEntryOutsideItsRulesIsRefused(array $fields, string $reason): void
    {
        $this->entry('acme/taken');

        $dialog = $this->post(self::LIST.'/new', $fields + ['name' => 'acme/fresh', 'type' => 'module', 'price' => '', 'demo' => '']);

        self::assertSame(self::phrase($reason, ['name' => 'acme/taken', 'max' => Money::rubles(Extension::PRICE)]), trim($dialog->filter('.flash-error')->text()));
        self::assertCount(1, self::extensions()->findAll());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function refused(): iterable
    {
        yield 'name outside Composer' => [['name' => 'shop'], 'extensions.refusal.name'];
        yield 'name in the catalog' => [['name' => 'acme/taken'], 'extensions.refusal.taken'];
        yield 'unknown type' => [['type' => 'plugin'], 'extensions.refusal.type'];
        yield 'zero price' => [['price' => '0'], 'extensions.refusal.price'];
        yield 'price beyond its column' => [['price' => '100000000'], 'extensions.refusal.price'];
        yield 'demo outside the web' => [['demo' => 'ftp://shop.example.test'], 'extensions.refusal.demo'];
    }

    #[Group('ACMS-UI-0074')]
    #[Group('ACMS-US-0035')]
    public function testListKeepsOperatorOrder(): void
    {
        $first = $this->entry('acme/first');
        $this->entry('acme/second');
        $third = $this->entry('acme/third');

        $listing = $this->post(self::LIST.'/order', [Order::FIELD => [(string) $third->getId(), (string) $first->getId()]]);

        self::assertSame(['acme/third', 'acme/second', 'acme/first'], self::names($listing));
        self::assertSame(['acme/third', 'acme/second', 'acme/first'], array_map(static fn (Extension $entry): string => $entry->getName(), self::extensions()->ordered()));
    }

    #[Group('ACMS-EXT-0001')]
    #[Group('ACMS-UI-0089')]
    #[Group('ACMS-US-0035')]
    public function testPendingEntriesLeadTheListNameTheirAuthorAndAreCountedInTheMenu(): void
    {
        $this->entry('acme/first', package: self::package('First'));
        $author = $this->author('79990000002');
        $this->entry('vendor/waiting', author: $author);
        self::assertSame('1', $this->client->request('GET', self::LIST)->filter('a.nav-item[href="'.self::LIST.'"] .badge')->text());

        $listing = $this->fragment(self::LIST);

        self::assertSame(['vendor/waiting', 'acme/first'], self::names($listing));
        $cell = self::cell($listing, 'vendor/waiting', self::phrase('extensions.column.author'));
        self::assertSame(self::service(LoginNames::class)->of($author->getUser()), $cell->filter('a strong')->text());
        self::assertSame(self::service(Entries::class)->url(AdminEntry::User, ['id' => $author->getUser()->getId()]), $cell->filter('a')->attr('href'));
    }

    /** @param list<string> $expected */
    #[Group('ACMS-EXT-0004')]
    #[Group('ACMS-EXT-0009')]
    #[Group('ACMS-US-0035')]
    #[DataProvider('states')]
    public function testStateFilterTakesEntriesOfTheState(ExtensionState $state, array $expected): void
    {
        $author = $this->author('79990000002');
        $this->entry('acme/published', package: self::package('Published'));
        $this->entry('acme/missing');
        $this->entry('vendor/pending', package: self::package('Pending', author: $author->getKey()), author: $author);
        $this->entry('vendor/keyed', package: self::package('Keyed', author: $author->getKey()), author: $author)->decide(Decision::Published);
        $this->entry('vendor/keyless', package: self::package('Keyless'), author: $author)->decide(Decision::Published);
        $this->entry('vendor/foreign', package: self::package('Foreign', author: $this->author('79990000003')->getKey()), author: $author)->decide(Decision::Published);
        $this->entry('vendor/rejected', author: $author)->decide(Decision::Rejected, 'Not a module');
        $this->entry('vendor/withdrawn', package: self::package('Withdrawn', author: $author->getKey()), author: $author)->decide(Decision::Withdrawn, 'Broken demo');
        $this->em->flush();

        self::assertSame($expected, self::names($this->fragment(self::LIST.'?state='.$state->value)));
    }

    /** @return iterable<string, array{ExtensionState, list<string>}> */
    public static function states(): iterable
    {
        yield 'pending' => [ExtensionState::Pending, ['vendor/pending']];
        yield 'published' => [ExtensionState::Published, ['acme/published', 'vendor/keyed']];
        yield 'missing' => [ExtensionState::Missing, ['acme/missing']];
        yield 'unclaimed' => [ExtensionState::Unclaimed, ['vendor/keyless', 'vendor/foreign']];
        yield 'rejected' => [ExtensionState::Rejected, ['vendor/rejected']];
        yield 'withdrawn' => [ExtensionState::Withdrawn, ['vendor/withdrawn']];
    }

    #[Group('ACMS-CORE-1198')]
    #[Group('ACMS-EXT-0009')]
    #[Group('ACMS-EXT-0014')]
    #[Group('ACMS-US-0035')]
    #[Group('ACMS-US-0044')]
    #[DataProvider('decisions')]
    public function testOperatorDecisionOnAuthorEntryReachesTheAuthor(Decision $from, Decision $decision, string $reason): void
    {
        $this->configure(self::MAIL);
        $author = $this->author('79990000002', 'author@example.org');
        $entry = $this->entry('vendor/tool', package: self::package('Tool', author: $author->getKey()), author: $author);
        $entry->decide($from, Decision::Pending === $from ? null : 'Earlier');
        $this->em->flush();
        $record = self::LIST.'/'.$entry->getId();

        $this->post($record, ['name' => 'vendor/other', 'type' => 'theme', 'demo' => '']);
        $card = $this->client->request('GET', $record);
        self::assertCount(0, $card->filter('input[name="name"]'), 'the operator does not edit fields of an author entry');
        self::assertSame(array_map(static fn (Decision $next): string => $next->value, $from->next()),
            $card->filter('form button[name="decision"]')->each(static fn (Crawler $button): string => (string) $button->attr('value')), 'the buttons of one form carry the decisions');

        $this->post($record.'/decide', ['decision' => $decision->value, 'reason' => $reason] + $this->openedAt($record));

        self::assertResponseHeaderSame('HX-Redirect', self::LIST);
        $entry = $this->reread($entry);
        self::assertSame(['vendor/tool', $decision, '' === $reason ? null : $reason], [$entry->getName(), $entry->getDecision(), $entry->getReason()]);
        self::assertEmailCount(1);
        self::assertStringContainsString('vendor/tool', (string) $this->letter()->getSubject());
        self::assertStringContainsString(self::phrase($entry->state()->label()), $this->letterText());
        self::assertStringContainsString($reason, $this->letterText());
    }

    #[Group('ACMS-CORE-1302')]
    public function testListenerOfTheDecisionTakesItBack(): void
    {
        $entry = $this->entry('vendor/tool', author: $this->author('79990000002', 'author@example.org'));
        $this->em->flush();
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(Decided::class, static function (Decided $event): never {
            throw new \RuntimeException($event->subject->getDecision()->value);
        });

        try {
            self::service(Moderation::class)->decide($entry, Decision::Published, '');
            self::fail('the listener fails the decision');
        } catch (\RuntimeException $failure) {
            self::assertSame(Decision::Published->value, $failure->getMessage());
        }

        self::assertSame(Decision::Pending->value, $this->em->getConnection()->fetchOne('SELECT decision FROM extension WHERE id = ?', [$entry->getId()]));
    }

    /** @return iterable<string, array{Decision, Decision, string}> */
    public static function decisions(): iterable
    {
        yield 'publication of a pending entry' => [Decision::Pending, Decision::Published, ''];
        yield 'rejection of a pending entry' => [Decision::Pending, Decision::Rejected, 'No demo'];
        yield 'withdrawal of a published entry' => [Decision::Published, Decision::Withdrawn, 'Broken demo'];
    }

    #[Group('ACMS-CORE-1198')]
    #[Group('ACMS-EXT-0009')]
    #[Group('ACMS-US-0035')]
    #[DataProvider('refusedDecisions')]
    public function testDecisionOutsideItsRuleIsRefused(Decision $from, string $decision, string $reason, string $refusal): void
    {
        $this->configure(self::MAIL);
        $author = $this->author('79990000002', 'author@example.org');
        $entry = $this->entry('vendor/tool', author: $author);
        $entry->decide($from, Decision::Pending === $from ? null : 'Earlier');
        $this->em->flush();

        $record = self::LIST.'/'.$entry->getId();
        $card = $this->post($record.'/decide', ['decision' => $decision, 'reason' => $reason] + $this->openedAt($record));

        self::assertSame(self::phrase($refusal, ['name' => 'vendor/tool']), trim($card->filter('.flash-error')->text()));
        self::assertSame($from, $this->reread($entry)->getDecision());
        self::assertEmailCount(0);
    }

    /** @return iterable<string, array{Decision, string, string, string}> */
    public static function refusedDecisions(): iterable
    {
        yield 'rejection without a reason' => [Decision::Pending, 'rejected', '  ', 'core.moderation.refusal.reason'];
        yield 'decision the state does not lead to' => [Decision::Pending, 'withdrawn', 'Broken demo', 'core.moderation.refusal.decision'];
        yield 'unknown decision' => [Decision::Pending, 'approved', '', 'core.moderation.refusal.decision'];
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-US-0035')]
    public function testFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $own = $this->entry('acme/shop');
        $author = $this->author('79990000002', 'author@example.org');
        $submitted = $this->entry('vendor/tool', author: $author);
        $this->em->flush();

        $record = self::LIST.'/'.$own->getId();
        $fields = ['name' => 'acme/shop', 'type' => 'module', 'price' => ''];
        $opened = $this->openedAt($record);
        $this->post($record, $fields + ['demo' => 'https://second.example.test'] + $opened);
        $form = $this->post($record, $fields + ['demo' => 'https://first.example.test'] + $opened);
        self::assertSame([self::phrase('core.form.stale'), 'https://first.example.test'], [trim($form->filter('.flash-error')->text()), $form->filter('input[name="demo"]')->attr('value')]);
        self::assertSame('https://second.example.test', $this->reread($own)->getDemo());

        $record = self::LIST.'/'.$submitted->getId();
        $opened = $this->openedAt($record);
        $this->reread($submitted)->describe('vendor/tool', ExtensionType::Theme, null, 'https://example.test');
        $this->em->flush();
        $card = $this->post($record.'/decide', ['decision' => 'rejected', 'reason' => 'No demo'] + $opened);
        self::assertSame([self::phrase('core.form.stale'), 'No demo'], [trim($card->filter('.flash-error')->text()), $card->filter('textarea[name="reason"]')->text(null, false)]);
        self::assertSame(Decision::Pending, $this->reread($submitted)->getDecision(), 'the operator decides on the entry seen');
    }

    #[Group('ACMS-CORE-1299')]
    #[Group('ACMS-CORE-1300')]
    #[Group('ACMS-EXT-0008')]
    #[Group('ACMS-US-0035')]
    public function testEntryImagesKeepTheirOrderAndTheirFilesLeaveWithThem(): void
    {
        $fields = ['name' => 'acme/shop', 'type' => 'theme', 'price' => '', 'demo' => ''];
        $images = self::service(ExtensionImages::class);
        $this->post(self::LIST.'/new', $fields, [SentPhotos::ADDED => [$this->picture('front.png'), $this->picture('back.png')]]);
        $entry = self::extensions()->named('acme/shop') ?? self::fail('the entry is not in the catalog');
        [$front, $back] = $entry->getImages();
        $record = self::LIST.'/'.$entry->getId();

        $dialog = $this->client->request('GET', $record)->filter('[data-photos] li');
        self::assertSame([$front, $back], $dialog->filter('input[type="hidden"]')->each(static fn (Crawler $kept): string => (string) $kept->attr('value')));
        self::assertSame(self::phrase('extensions.column.cover'), $dialog->first()->attr('data-first'));

        $this->edit($record, $fields + [ExtensionImages::KEPT => [$back, $front]]);
        self::assertSame([$back, $front], $this->reread($entry)->getImages());
        self::assertStringEndsWith('/'.$back, (string) self::cell($this->fragment(self::LIST), 'acme/shop', self::phrase('extensions.column.cover'))->filter('img')->attr('src'),
            'the first image is the cover of the row');

        $refused = $this->edit($record, $fields + [ExtensionImages::KEPT => [$back, $front]],
            [SentPhotos::ADDED => array_map(fn (int $number): UploadedFile => $this->picture($number.'.png'), range(1, ExtensionImages::MAX - 1))]);
        self::assertSame(self::phrase('core.photo.limit', ['limit' => ExtensionImages::MAX]), trim($refused->filter('.flash-error')->text()));
        self::assertSame([$back, $front], $this->reread($entry)->getImages());

        $this->edit($record, $fields + [ExtensionImages::KEPT => [$back]]);
        self::assertNull($images->path($front), 'an image out of the entry takes its file');
        self::assertNotNull($images->path($back));

        $this->post($record.'/drop');
        self::assertNull($images->path($back), 'a dropped entry takes its files');
    }

    #[Group('ACMS-CORE-0072')]
    #[Group('ACMS-CORE-1299')]
    public function testRemovedAuthorTakesTheImagesOfItsEntries(): void
    {
        $author = $this->author('79990000003');
        $name = $this->pictured($this->entry('acme/foreign', author: $author), 'cover.png')->getImages()[0];

        self::service(UserRemoval::class)->remove($author->getUser());
        self::service(StaleFiles::class)->release();

        self::assertNull(self::service(ExtensionImages::class)->path($name));
        self::assertNull(self::extensions()->named('acme/foreign'));
    }

    #[Group('ACMS-US-0035')]
    public function testListTakesItsRowsByOneQuery(): void
    {
        $this->assertListingKeepsItsQueries(self::LIST, function (int $from, int $to): void {
            foreach (range($from, $to) as $number) {
                $this->entry('acme/entry-'.$number, author: $this->author(\sprintf('7998%07d', $number)));
            }
        });
    }

    /** @return list<string> */
    private static function names(Crawler $listing): array
    {
        return $listing->filter('tbody tr')->each(static fn (Crawler $row): string => $row->filter('strong')->first()->text());
    }
}
