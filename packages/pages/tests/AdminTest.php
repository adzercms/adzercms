<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Text\ValueSections;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\MenuForm;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Repository\MenuEntryRepository;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Repository\PageHeadRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use AdzerCMS\Pages\Tests\Fixture\Lounge;
use AdzerCMS\Shop\Controller\StorefrontController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class AdminTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const LIST = '/admin/pages';
    private const HEADS = '/admin/pages/seo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-PAGE-0003')]
    #[Group('ACMS-PAGE-0017')]
    #[Group('ACMS-UI-0225')]
    #[Group('ACMS-US-0071')]
    public function testPageOfAnotherModuleChosenAsHomeReplacesThePageAtTheRoot(): void
    {
        $root = new Page('Welcome', Page::ROOT);
        $root->edit('Welcome', Page::ROOT, null, true, null);
        $this->em->persist($root);
        $this->em->flush();
        $this->configure([Indexing::NAME => '1']);
        self::assertSame(['Welcome', '/', '✓'], self::cells($this->fragment(self::LIST), 0));

        $this->configure([Home::NAME => StorefrontController::PAGE]);
        self::assertSame(
            ['Welcome', '/ '.self::phrase(t('pages.page.replaced', ['page' => t('shop.storefront.title')])), '✓'],
            self::cells($this->fragment(self::LIST), 0),
        );
        $home = $this->client->request('GET', '/');
        self::assertSame(self::phrase('shop.storefront.title'), $home->filter('h1')->text());
        $this->client->request('GET', '/sitemap.xml');
        self::assertSame(1, substr_count((string) $this->client->getResponse()->getContent(), '<loc>http://localhost/</loc>'));

        $this->configure([Home::NAME => Home::PATH]);
        self::assertSame('Welcome', $this->client->request('GET', '/')->filter('h1')->text());
    }

    #[Group('ACMS-CORE-1096')]
    #[Group('ACMS-PAGE-0005')]
    #[Group('ACMS-PAGE-0017')]
    #[Group('ACMS-PAGE-0018')]
    #[Group('ACMS-US-0071')]
    public function testOwnerBuildsPageOfBlocksSeenByVisitorAfterSaving(): void
    {
        $this->post(self::LIST.'/new', ['title' => 'Tariffs', 'path' => 'Tariffs/']);
        $page = self::service(PageRepository::class)->findOneBy(['path' => '/tariffs']) ?? self::fail('the page is not created at its address');
        $record = self::LIST.'/'.$page->getId();
        self::assertResponseHeaderSame('HX-Redirect', $record);
        self::assertSame(['Tariffs', '/tariffs', '✗'], self::cells($this->fragment(self::LIST), 0));

        $preview = $this->arrive($record)->filter('.card-actions a[target="_blank"]')->attr('href');
        $this->client->request('GET', (string) $preview);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        $this->client->request('GET', '/tariffs');
        self::assertResponseStatusCodeSame(404, 'an unpublished page is seen only by its preview');

        $dialog = $this->client->request('GET', $record.'/blocks/new?type=advantages');
        self::assertCount(2, $dialog->filter('input[name^="value[points]"][name$="[title]"]'), 'a group of rows opens with blank rows of input');
        $this->post($record.'/blocks/new', ['type' => 'advantages', 'value' => ['title' => 'Why us', 'points' => [['title' => 'Fiber', 'text' => 'To the house'], ['title' => '', 'text' => '']]]]);
        self::assertResponseHeaderSame('HX-Redirect', $record);
        $refused = $this->post($record.'/blocks/new', ['type' => 'hero', 'value' => ['title' => 'Internet', 'button' => 'Plans', 'link' => 'ftp://plans']]);
        self::assertCount(1, $refused->filter('.flash-error'), 'a value refused by the block type is not saved');
        $this->post($record.'/blocks/new', ['type' => 'hero', 'value' => ['title' => 'Internet', 'button' => 'Plans', 'link' => '#lead']]);
        $blocks = self::service(PageBlockRepository::class)->of($page);
        self::assertSame(['advantages', 'hero'], array_map(static fn (PageBlock $block): string => $block->getType(), $blocks));

        $dialog = $this->client->request('GET', self::LIST.'/blocks/'.$blocks[0]->getId());
        self::assertSame(['Fiber', '', ''], $dialog->filter('input[name^="value[points]"][name$="[title]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')), 'filled rows go first, blank rows follow');
        $this->edit(self::LIST.'/blocks/'.$blocks[0]->getId(), ['value' => ['title' => 'Why us', 'points' => [['title' => 'Fiber', 'text' => 'To the house'], ['title' => 'Support', 'text' => 'Around the clock']]]]);
        $listing = $this->post($record.'/blocks/order', [Order::FIELD => [(string) $blocks[1]->getId(), (string) $blocks[0]->getId()]]);
        self::assertSame(['Internet · Plans · #lead', 'Why us · Fiber · Support'], $listing->filter('tbody tr td:nth-child(3)')->each(static fn (Crawler $cell): string => trim($cell->text())));

        $this->edit($record, ['title' => 'Tariffs', 'path' => '/tariffs', 'description' => 'Plans of the network', 'published' => '1']);
        self::assertResponseRedirects($record);
        $visit = $this->client->request('GET', '/tariffs');
        self::assertSame(['Internet'], $visit->filter('.site-main h1')->each(static fn (Crawler $node): string => trim($node->text())));
        self::assertSame(['Why us'], $visit->filter('.site-main h2')->each(static fn (Crawler $node): string => trim($node->text())));
        self::assertStringContainsString('Around the clock', $visit->filter('.site-points')->text());
        self::assertStringEndsWith('/tariffs', (string) $this->arrive($record)->filter('.card-actions a[target="_blank"]')->attr('href'));

        $retired = new PageBlock(self::service(PageRepository::class)->find($page->getId()) ?? self::fail('the page is gone'), 'retired', ['title' => 'Gone']);
        $retired->place(\count($blocks) + 1);
        $this->em->persist($retired);
        $this->em->flush();
        $row = $this->arrive($record)->filter('tbody tr')->last();
        self::assertSame(self::phrase(t('pages.block.unavailable')), trim($row->filter('.badge')->text()), 'a block of a removed module is marked and keeps its values');
        self::assertNull($row->attr('data-record'));

        $this->post(self::LIST.'/blocks/'.$blocks[1]->getId().'/drop');
        self::assertCount(0, $this->client->request('GET', '/tariffs')->filter('.site-hero'));
        $this->post($record.'/drop');
        self::assertCount(0, self::service(PageBlockRepository::class)->findAll(), 'a dropped page takes its blocks');
        $this->client->request('GET', '/tariffs');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-PAGE-0012')]
    #[Group('ACMS-PAGE-0013')]
    #[Group('ACMS-US-0071')]
    public function testBlockPictureReachesVisitorAndItsFileLeavesWithIt(): void
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();
        self::assertCount(0, $this->client->request('GET', $record.'/blocks/new?type=call')->filter('input[type="file"]'), 'a call carries no picture');

        $hero = $this->hero($page, 'Internet');
        $first = $hero->getValues()['picture'];
        $this->client->request('GET', (string) $this->client->request('GET', '/')->filter('.site-hero img')->attr('src'));
        self::assertResponseHeaderSame('Content-Type', 'image/webp');
        self::assertSame(['Internet'], $this->arrive($record)->filter('tbody tr td:nth-child(3)')->each(static fn (Crawler $cell): string => trim($cell->text())), 'the summary carries no file name');

        $edit = self::LIST.'/blocks/'.$hero->getId();
        $refused = $this->edit($edit, ['value' => ['title' => 'Internet', 'picture' => $first]], ['value' => ['picture' => $this->scratchFile('fake.png', 'not a picture')]]);
        self::assertSame(self::phrase(t('core.photo.type', ['name' => 'fake.png'])), trim($refused->filter('.flash-error')->text()));
        self::assertSame($first, $refused->filter('input[type="hidden"][name="value[picture]"]')->attr('value'), 'a refused file leaves the stored picture');

        $this->edit($edit, ['value' => ['title' => 'Internet']], ['value' => ['picture' => $this->picture('next.png')]]);
        $next = $this->reread($hero)->getValues()['picture'];
        self::assertNotSame($first, $next);
        self::assertNull(self::service(Pictures::class)->path($first), 'a replaced picture takes its file');

        $this->edit($edit, ['value' => ['title' => 'Internet', 'picture' => '']]);
        self::assertSame(['title' => 'Internet'], $this->reread($hero)->getValues());
        self::assertNull(self::service(Pictures::class)->path($next), 'a dropped picture takes its file');

        $dropped = $this->hero($page, 'Fiber');
        $this->post(self::LIST.'/blocks/'.$dropped->getId().'/drop');
        self::assertNull(self::service(Pictures::class)->path($dropped->getValues()['picture']), 'a dropped block takes its file');

        $kept = $this->hero($page, 'Support')->getValues()['picture'];
        $copy = new PageBlock($this->reread($page), 'hero', ['title' => 'Support copy', 'picture' => $kept]);
        $this->em->persist($copy);
        $this->em->flush();
        $this->post(self::LIST.'/blocks/'.$copy->getId().'/drop');
        self::assertNotNull(self::service(Pictures::class)->path($kept), 'a picture another block holds stays');
        $this->post($record.'/drop');
        self::assertNull(self::service(Pictures::class)->path($kept), 'a dropped page takes the files of its blocks');
    }

    #[Group('ACMS-PAGE-0012')]
    #[Group('ACMS-PAGE-0019')]
    #[Group('ACMS-US-0070')]
    #[Group('ACMS-US-0071')]
    public function testCardPicturesReachVisitorAndTheirFilesLeaveWithTheirCells(): void
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();
        $other = $this->hero($page, 'Internet')->getValues()['picture'] ?? self::fail('the hero picture is not stored');

        $refused = $this->post($record.'/blocks/new', ['type' => 'cards', 'value' => ['title' => 'Works', 'cards' => [['title' => 'Board', 'link' => 'ftp://board']]]]);
        self::assertSame(self::phrase(t('pages.refusal.link', ['field' => t('pages.field.card_link')])), trim($refused->filter('.flash-error')->text()));
        $this->post($record.'/blocks/new', ['type' => 'cards', 'value' => ['title' => 'Works', 'cards' => [
            ['title' => 'Board', 'text' => "Ads board\nStack: Java", 'link' => 'https://board.example'],
            ['title' => 'Plans', 'link' => '/plans'],
        ]]], ['value' => ['cards' => [['picture' => $this->picture('board.png')]]]]);
        $cards = array_find(self::service(PageBlockRepository::class)->of($page), static fn (PageBlock $block): bool => 'cards' === $block->getType()) ?? self::fail('the cards are not added');
        $first = self::pictures($cards)[0] ?? self::fail('the card picture is not stored');
        self::assertSame('Works · Board · Plans', trim($this->arrive($record)->filter('tbody tr')->last()->filter('td:nth-child(3)')->text()), 'the summary carries no file name');

        $visit = $this->client->request('GET', '/');
        $links = $visit->filter('.site-cards a');
        self::assertSame(['https://board.example', '_blank', 'noopener'], [$links->eq(0)->attr('href'), $links->eq(0)->attr('target'), $links->eq(0)->attr('rel')]);
        self::assertSame(['/plans', null], [$links->eq(1)->attr('href'), $links->eq(1)->attr('target')], 'an address of the site opens in place');
        self::assertSame(['Ads board', 'Stack: Java'], $links->eq(0)->filter('p')->each(static fn (Crawler $line): string => $line->text()));
        $this->client->request('GET', (string) $visit->filter('.site-cards img')->attr('src'));
        self::assertResponseHeaderSame('Content-Type', 'image/webp');

        $edit = self::LIST.'/blocks/'.$cards->getId();
        self::assertSame($first, $this->client->request('GET', $edit)->filter('input[type="hidden"][name="value[cards][0][picture]"]')->attr('value'));
        $rows = [['picture' => $first, 'title' => 'Board'], ['picture' => $other, 'title' => 'Plans'], ['picture' => 'gone.webp', 'title' => 'Gone']];
        $this->edit($edit, ['value' => ['title' => 'Works', 'cards' => $rows]], ['value' => ['cards' => [['picture' => $this->picture('next.png')]]]]);
        $pictures = self::pictures($this->reread($cards));
        $next = $pictures[0] ?? self::fail('the replacing picture is not stored');
        self::assertNotSame($first, $next);
        self::assertSame([$other, null], [$pictures[1], $pictures[2]], 'a cell takes a photo of the module by its name, a name out of the photos leaves it empty');
        self::assertNull(self::service(Pictures::class)->path($first), 'a replaced picture takes its file');
        self::assertNotNull(self::service(Pictures::class)->path($other), 'a foreign name keeps its file');

        $this->edit($edit, ['value' => ['title' => 'Works', 'cards' => [['picture' => '', 'title' => 'Board']]]]);
        self::assertEquals(['title' => 'Works', 'cards' => '[{"title":"Board"}]'], $this->reread($cards)->getValues());
        self::assertNull(self::service(Pictures::class)->path($next), 'a dropped picture takes its file');

        $this->edit($edit, ['value' => ['title' => 'Works', 'cards' => [['title' => 'Board']]]], ['value' => ['cards' => [['picture' => $this->picture('last.png')]]]]);
        $last = self::pictures($this->reread($cards))[0] ?? self::fail('the new card picture is not stored');
        $this->post($edit.'/drop');
        self::assertNull(self::service(Pictures::class)->path($last), 'a dropped block takes the files of its cells');
    }

    #[Group('ACMS-PAGE-0034')]
    #[Group('ACMS-US-0071')]
    public function testPageGoesToLinksWithItsPictureAndItsFileLeavesWithIt(): void
    {
        $settings = ['title' => 'Plans', 'path' => '/plans', 'published' => '1'];
        $page = new Page('Plans', '/plans');
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();
        $card = fn (): string => (string) $this->reread($page)->getCard();
        $head = fn (string $name): ?string => $this->client->request('GET', '/plans')->filter($name)->attr('content', '');

        $this->edit($record, $settings, ['card' => $this->picture('card.png')]);
        $first = $card();
        self::assertSame('summary_large_image', $head('meta[name="twitter:card"]'));
        $this->client->request('GET', (string) $head('meta[property="og:image"]'));
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertSame([Photos::CARD_WIDTH, Photos::CARD_HEIGHT], \array_slice(getimagesizefromstring((string) $this->client->getResponse()->getContent()) ?: [], 0, 2), 'networks take the picture of their size');

        $refused = $this->edit($record, ['card' => $first] + $settings, ['card' => $this->scratchFile('fake.png', 'not a picture')]);
        self::assertSame(self::phrase(t('core.photo.type', ['name' => 'fake.png'])), trim($refused->filter('.field-refusal')->text()));
        self::assertSame($first, $refused->filter('input[type="hidden"][name="card"]')->attr('value'), 'a refused file leaves the stored picture');
        $this->edit($record, ['card' => 'gone.webp'] + $settings);
        self::assertResponseStatusCodeSame(422, 'a name out of the photos is not saved');

        $hero = new PageBlock($this->reread($page), 'hero', ['title' => 'Plans', 'picture' => $first]);
        $this->em->persist($hero);
        $this->em->flush();
        $this->post(self::LIST.'/blocks/'.$hero->getId().'/drop');
        self::assertNotNull(self::service(Pictures::class)->path($first), 'a dropped block leaves the picture of the page');

        $this->edit($record, $settings, ['card' => $this->picture('next.png')]);
        $next = $card();
        self::assertNull(self::service(Pictures::class)->path($first), 'a replaced picture takes its file');
        $this->edit($record, ['card' => ''] + $settings);
        self::assertNull(self::service(Pictures::class)->path($next), 'a dropped picture takes its file');
        self::assertSame('summary', $head('meta[name="twitter:card"]'));

        $this->edit($record, $settings, ['card' => $this->picture('last.png')]);
        $last = $card();
        $this->post($record.'/drop');
        self::assertNull(self::service(Pictures::class)->path($last), 'a dropped page takes its file');
    }

    #[Group('ACMS-PAGE-0035')]
    #[Group('ACMS-PAGE-0036')]
    #[Group('ACMS-US-0071')]
    public function testOwnerHidesHeaderAndFooterOfPageAndClosesItToSearch(): void
    {
        $this->configure([Indexing::NAME => '1']);
        $settings = ['title' => 'Plans', 'path' => '/plans', 'published' => '1'];
        $page = new Page('Plans', '/plans');
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();
        $frame = function (): array {
            $visit = $this->client->request('GET', '/plans');

            return [$visit->filter('.site-header')->count(), $visit->filter('.site-footer')->count(), 'noindex, nofollow' === $this->client->getResponse()->headers->get('X-Robots-Tag')];
        };
        $listed = fn (): bool => str_contains((string) $this->client->request('GET', '/sitemap.xml')->text(), '/plans');

        $this->edit($record, $settings);
        self::assertSame([1, 1, false], $frame());
        self::assertTrue($listed());

        $this->edit($record, ['header_hidden' => '1'] + $settings);
        self::assertSame([0, 1, false], $frame());
        $this->edit($record, ['footer_hidden' => '1', 'unindexed' => '1'] + $settings);
        self::assertSame([1, 0, true], $frame());
        self::assertFalse($listed(), 'a page closed to search is out of the page list');
        self::assertSame(['footer_hidden', 'unindexed'], $this->arrive($record)->filter('form[enctype] input[type="checkbox"][checked]:not([name="published"])')->each(static fn (Crawler $box): string => (string) $box->attr('name')));
    }

    #[Group('ACMS-CORE-1158')]
    #[Group('ACMS-FLOW-0021')]
    #[Group('ACMS-US-0071')]
    public function testBlockTextCarriesModuleValuesListedAtItsField(): void
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();

        self::assertContains('{{core.home}}', $this->client->request('GET', $record.'/blocks/new?type=text')->filter('.text-values dt')->each(static fn (Crawler $name): string => trim($name->text())));
        self::assertCount(1, $this->client->request('GET', $record.'/blocks/new?type=questions')->filter('.text-values'), 'a group of rows lists the values once');

        $text = 'Enter [the cabinet]({{core.home}}) {{core.nowhere}}';
        $refused = $this->post($record.'/blocks/new', ['type' => 'text', 'value' => ['title' => 'Cabinet', 'text' => $text]]);
        self::assertStringContainsString('{{core.nowhere}}', $refused->filter('.flash-error')->text());
        self::assertSame($text, $refused->filter('textarea[name="value[text]"]')->text(null, false), 'the entered text stays');

        $this->post($record.'/blocks/new', ['type' => 'text', 'value' => ['title' => 'Cabinet', 'text' => 'Enter [the cabinet]({{core.home}})']]);
        self::assertSame(self::service(ValueSections::class)->section(ValueSections::CORE)['home'], $this->client->request('GET', '/')->filter('.site-main .prose a')->attr('href'));
    }

    #[Group('ACMS-PAGE-0023')]
    #[Group('ACMS-FLOW-0021')]
    #[Group('ACMS-US-0071')]
    public function testPageTitleAndDescriptionCarryModuleValues(): void
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $record = self::LIST.'/'.$page->getId();
        self::assertCount(1, $this->arrive($record)->filter('.text-values'), 'the page record lists the values');

        $refused = $this->edit($record, ['title' => 'Cabinet {{core.nowhere}}', 'path' => '/', 'description' => 'Enter {{core.elsewhere}}', 'published' => '1']);
        $refusals = $refused->filter('.field-refusal')->each(static fn (Crawler $refusal): string => $refusal->text());
        self::assertCount(2, $refusals, 'an unknown value refuses the title and the description');
        self::assertStringContainsString('{{core.nowhere}}', $refusals[0]);
        self::assertStringContainsString('{{core.elsewhere}}', $refusals[1]);

        $this->edit($record, ['title' => 'Cabinet {{core.home}}', 'path' => '/', 'description' => 'Enter {{core.home}}', 'published' => '1']);
        $home = self::service(ValueSections::class)->section(ValueSections::CORE)['home'] ?? null;
        self::assertIsString($home);
        $visit = $this->client->request('GET', '/');
        self::assertSame(
            ['Cabinet '.$home, 'Cabinet '.$home, 'Enter '.$home, 'Cabinet '.$home],
            [$visit->filter('title')->text(), $visit->filter('meta[property="og:title"]')->attr('content'), $visit->filter('meta[name="description"]')->attr('content'), $visit->filter('.site-main h1')->text()],
            'the visitor sees the current values in the title, the link card, the description and the heading',
        );
        self::assertSame(
            ['Cabinet '.$home, 'Cabinet '.$home],
            [trim($this->arrive($record)->filter('.record-title')->text()), trim($this->client->request('GET', self::LIST.'/menu/new')->filter('option[value="page:'.$page->getId().'"]')->text())],
            'the owner sees them in the page record and among the menu targets',
        );
    }

    #[Group('ACMS-PAGE-0056')]
    #[Group('ACMS-PAGE-0057')]
    #[Group('ACMS-SEO-0037')]
    #[Group('ACMS-US-0071')]
    public function testOwnerGivesTitleAndDescriptionToPageOfAnotherModule(): void
    {
        $page = new Page('Contacts', '/contacts');
        $page->edit('Contacts', '/contacts', null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $head = function (): array {
            $visit = $this->client->request('GET', '/shop');

            return [$visit->filter('title')->text(), $visit->filter('meta[property="og:title"]')->attr('content'), $visit->filter('meta[name="description"]')->attr('content')];
        };
        $default = $head();

        $rows = $this->fragment(self::HEADS)->filter('tbody tr');
        self::assertCount(0, $rows->reduce(static fn (Crawler $row): bool => str_contains($row->text(), '/contacts')), 'a page of the module has fields of its own');
        $record = (string) $rows->reduce(static fn (Crawler $row): bool => '/shop' === trim($row->filter('td')->eq(1)->text()))->attr('data-record');
        self::assertCount(1, $this->client->request('GET', $record)->filter('.text-values'), 'the dialog lists the values');

        $refused = $this->edit($record, ['title' => str_repeat('t', Page::TITLE + 1), 'description' => 'Enter {{core.nowhere}}']);
        self::assertCount(2, $refused->filter('.field-refusal'));
        self::assertSame($default, $head(), 'refused texts are not saved');

        $this->edit($record, ['title' => 'Mugs & "cups" {{core.home}}', 'description' => '']);
        self::assertResponseHeaderSame('HX-Redirect', self::HEADS);
        $home = self::service(ValueSections::class)->section(ValueSections::CORE)['home'] ?? null;
        self::assertIsString($home);
        $title = 'Mugs & "cups" '.$home;
        self::assertSame([$title, $title, $default[2]], $head(), 'an empty field leaves the text of the module');

        $this->edit($record, ['title' => '', 'description' => '']);
        self::assertSame($default, $head());
        self::assertCount(0, self::service(PageHeadRepository::class)->findAll(), 'a record without texts is dropped');
    }

    #[Group('ACMS-PAGE-0002')]
    #[Group('ACMS-US-0071')]
    #[DataProvider('addresses')]
    public function testAddressOfAnotherPageOrModuleSectionIsNotSaved(string $path, string $reason): void
    {
        $page = new Page('About', '/about');
        $this->em->persist($page);
        $this->em->flush();

        $dialog = $this->post(self::LIST.'/new', ['title' => 'Other', 'path' => $path]);

        self::assertSame(self::phrase(t($reason, ['path' => $path, 'title' => 'About'])), trim($dialog->filter('.field-refusal')->text()));
        self::assertSame(1, self::service(PageRepository::class)->count());
    }

    #[Group('ACMS-PAGE-0004')]
    #[Group('ACMS-PAGE-0020')]
    #[Group('ACMS-US-0071')]
    public function testChangedAddressLeadsToPageAndPassesToPageTakingIt(): void
    {
        $tariffs = new Page('Tariffs', '/tariffs');
        $tariffs->edit('Tariffs', '/tariffs', null, true, null);
        $this->em->persist($tariffs);
        $this->em->flush();
        $record = self::LIST.'/'.$tariffs->getId();

        $this->edit($record, ['title' => 'Tariffs', 'path' => '/plans', 'former' => "/prices\n/Rates\n/Old_Site/Prices.html", 'published' => '1']);
        self::assertResponseRedirects($record);
        foreach (['/tariffs', '/prices', '/rates', '/old_site/prices.html', '/Old_Site/Prices.html'] as $former) {
            $this->client->request('GET', $former);
            self::assertResponseRedirects('http://localhost/plans', 301, $former);
        }
        self::assertSame("/prices\n/rates\n/old_site/prices.html\n/tariffs", trim($this->arrive($record)->filter('textarea[name="former"]')->text(null, false)));

        $refused = $this->edit($record, ['title' => 'Tariffs', 'path' => '/plans', 'former' => '/admin/pages', 'published' => '1']);
        self::assertSame(self::phrase(t('pages.refusal.path_route', ['path' => '/admin/pages'])), trim($refused->filter('.field-refusal')->text()));
        $refused = $this->edit($record, ['title' => 'Tariffs', 'path' => '/plans', 'former' => '/prices.php?id=1', 'published' => '1']);
        self::assertSame(self::phrase(t('pages.refusal.former', ['path' => '/prices.php?id=1'])), trim($refused->filter('.field-refusal')->text()));

        $this->post(self::LIST.'/new', ['title' => 'Prices', 'path' => '/prices']);
        self::assertNotNull(self::service(PageRepository::class)->findOneBy(['path' => '/prices']), 'a former address is free for another page');
        self::assertSame("/rates\n/old_site/prices.html\n/tariffs", trim($this->arrive($record)->filter('textarea[name="former"]')->text(null, false)));
        $this->client->request('GET', '/prices');
        self::assertResponseStatusCodeSame(404, 'the page taking a former address answers it once published');
    }

    #[Group('ACMS-PAGE-0007')]
    #[Group('ACMS-PAGE-0022')]
    #[Group('ACMS-US-0071')]
    public function testOwnerArrangesMenuOfPagesSectionsAndLinks(): void
    {
        $tariffs = new Page('Tariffs', '/tariffs');
        $tariffs->edit('Tariffs', '/tariffs', null, true, 'Plans');
        $this->em->persist($tariffs);
        $this->em->persist(new Page('Draft', '/draft'));
        $this->em->flush();
        $menu = self::LIST.'/menu';
        $link = self::phrase(t('pages.menu.link'));
        $options = fn (): array => $this->client->request('GET', $menu.'/new')->filter('select[name="target"] option')->each(
            static fn (Crawler $option): array => [trim($option->text()), (string) $option->attr('value')],
        );
        $visited = fn (): array => $this->client->request('GET', '/tariffs')->filter('.site-nav a')->each(static fn (Crawler $item): string => trim($item->text()));
        $targets = array_column($options(), 1, 0);
        $shop = [self::phrase(t('shop.storefront.title')), self::phrase(t('shop.cart.title'))];
        $halls = implode(', ', Lounge::HALLS);
        self::assertSame(['Tariffs', 'Draft', ...Lounge::HALLS, $link], array_keys($targets), 'the dialog offers every page, a section of the group and a link: the other sections are in the menu until the owner arranges it');

        foreach (['Tariffs', 'Draft'] as $label) {
            $this->post($menu.'/new', [MenuForm::TARGET => $targets[$label]]);
            self::assertResponseHeaderSame('HX-Redirect', $menu);
        }
        self::assertSame([...Lounge::HALLS, $link], array_column($options(), 0), 'a page in the menu is offered no more');
        $refused = $this->post($menu.'/new', [MenuForm::TARGET => $targets['Tariffs']]);
        self::assertSame(self::phrase(t('pages.refusal.menu_target')), trim($refused->filter('.field-refusal')->text()));
        $refused = $this->post($menu.'/new', [MenuForm::TARGET => MenuForm::LINK, MenuForm::LABEL => '', MenuForm::ADDRESS => 'ftp://plans']);
        self::assertCount(2, $refused->filter('.field-refusal'), 'a link needs a label and an address of a button');
        $refused = $this->post($menu.'/new', [MenuForm::TARGET => MenuForm::LINK, MenuForm::LABEL => 'Plans', MenuForm::ADDRESS => '#tariffs']);
        self::assertSame(self::phrase(t('pages.refusal.menu_link')), trim($refused->filter('.field-refusal')->text()), 'an item of every page names the page of its block');
        $this->post($menu.'/new', [MenuForm::TARGET => MenuForm::LINK, MenuForm::LABEL => 'Channel', MenuForm::ADDRESS => 'https://t.me/village']);

        self::assertSame(
            [[Lounge::LABEL, '/admin/pages', '✓', ''], [$halls, '/admin/pages/1, /admin/pages/2', '✓', ''], [$shop[0], '/shop', '✓', ''], [$shop[1], '/shop/cart', '✓', ''], ['Plans', '/tariffs', '✓', ''], ['Draft', '/draft', '✗', ''], ['Channel', 'https://t.me/village', '✓', '']],
            array_map(fn (int $row): array => self::cells($this->fragment($menu), $row), range(0, 6)),
            'the first item stands after the sections of the modules; an item shows its label and address, an unpublished page is not shown to the visitor',
        );

        $entries = self::service(MenuEntryRepository::class)->ordered(null);
        [$lounge, $group, $store, $cart, $plans, $draft, $channel] = array_map(static fn (MenuEntry $entry): string => (string) $entry->getId(), $entries);
        $this->post($menu.'/order', [Order::FIELD => [$channel, $lounge, $plans, $draft, $group, $store, $cart]]);
        $this->edit($menu.'/'.$lounge, [MenuForm::TARGET => MenuForm::LINK, MenuForm::LABEL => 'Plans below', MenuForm::ADDRESS => '/#tariffs']);
        foreach ([$channel, $store, $cart] as $removed) {
            $this->post($menu.'/'.$removed.'/drop');
        }
        self::assertSame(['Plans below', 'Plans', ...Lounge::HALLS], $visited(), 'the visitor sees the menu in the order of the list with the edited and without the removed items');
        self::assertSame([Lounge::LABEL, ...Lounge::HALLS, ...$shop, $link], array_column($options(), 0), 'a section out of the menu is offered');

        $this->post($menu.'/'.$group.'/drop');
        self::assertContains($halls, array_column($options(), 0), 'the sections of one route are offered as a group');
    }

    #[Group('ACMS-PAGE-0062')]
    #[Group('ACMS-UI-0226')]
    #[Group('ACMS-US-0071')]
    public function testOwnerNamesASectionAndMarksItemsWithIcons(): void
    {
        $page = new Page('Contacts', '/contacts');
        $page->edit('Contacts', '/contacts', null, true, null);
        $store = MenuEntry::ofSection(StorefrontController::PAGE);
        $contacts = MenuEntry::ofPage($page);
        $halls = MenuEntry::ofSection(Lounge::HALL);
        foreach ([$page, $store, $contacts, $halls] as $record) {
            $this->em->persist($record);
        }
        $this->em->flush();
        $menu = self::LIST.'/menu/';
        $shown = fn (): array => $this->client->request('GET', '/contacts')->filter('.site-nav a')->each(static fn (Crawler $item): string => trim($item->text()).' '.$item->filter('svg')->count());
        $title = self::phrase(t('shop.storefront.title'));
        self::assertEqualsCanonicalizing([$title.' 1', 'Contacts 0', 'Hall 1 0', 'Hall 2 0'], $shown(), 'a section comes with the icon of its module');

        $section = [MenuForm::TARGET => MenuForm::target($store)];
        $refused = $this->edit($menu.$store->getId(), $section + [MenuForm::LABEL => str_repeat('a', Page::MENU + 1)]);
        self::assertSame(self::phrase(t('pages.refusal.menu_link_label', ['limit' => Page::MENU])), trim($refused->filter('.field-refusal')->text()));

        $this->edit($menu.$store->getId(), $section + [MenuForm::LABEL => 'Catalog']);
        $this->edit($menu.$contacts->getId(), [MenuForm::TARGET => MenuForm::target($contacts), MenuForm::ICON => MenuIcon::Phone->value]);
        $this->edit($menu.$halls->getId(), [MenuForm::TARGET => MenuForm::target($halls), MenuForm::LABEL => 'Halls', MenuForm::ICON => MenuIcon::Place->value]);

        self::assertEqualsCanonicalizing(['Catalog 1', 'Contacts 1', 'Hall 1 0', 'Hall 2 0'], $shown(), 'a group has neither a label nor an icon');
        self::assertSame(MenuIcon::Phone->value, $this->arrive($menu.$contacts->getId())->filter('select[name="icon"] option[selected]')->attr('value'));
        $this->edit($menu.$store->getId(), $section + [MenuForm::LABEL => '']);
        self::assertContains($title.' 1', $shown(), 'without its own label a section has the label of its module');
    }

    #[Group('ACMS-PAGE-0022')]
    #[Group('ACMS-PAGE-0059')]
    #[Group('ACMS-US-0071')]
    public function testMenuFollowsSectionsOfModulesUntilOwnerArrangesIt(): void
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $this->em->flush();
        $menu = self::LIST.'/menu';
        $labels = [Lounge::LABEL, ...Lounge::HALLS, self::phrase(t('shop.storefront.title')), self::phrase(t('shop.cart.title'))];
        $listed = static fn (Crawler $list): array => $list->filter('tbody td strong')->each(static fn (Crawler $label): string => trim($label->text()));

        self::assertSame($labels, $this->client->request('GET', '/')->filter('.site-nav a')->each(static fn (Crawler $item): string => trim($item->text())));
        $list = $this->arrive($menu);
        self::assertSame([$labels, 0], [$listed($list), $list->filter('tr[data-record], td.row-handle')->count()], 'the list shows them without actions');

        $this->client->submit($list->filter('form[action="'.$menu.'/settle"]')->form());
        $list = $this->client->followRedirect();
        self::assertSame([[$labels[0], $labels[1].', '.$labels[2], $labels[3], $labels[4]], 4, 0], [$listed($list), $list->filter('tr[data-record]')->count(), $list->filter('form[action="'.$menu.'/settle"]')->count()], 'arranged, they are items of the owner');
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-US-0071')]
    public function testFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $page = new Page('Plans', '/plans');
        $block = new PageBlock($page, 'text', ['title' => 'Plans', 'text' => 'Fiber']);
        $entry = MenuEntry::ofLink('Plans', '/plans');
        foreach ([$page, $block, $entry] as $record) {
            $this->em->persist($record);
        }
        $this->em->flush();
        $head = (string) $this->fragment(self::HEADS)->filter('tbody tr')->first()->attr('data-record');

        $this->assertStaleFormRefused(self::LIST.'/'.$page->getId(), static fn (string $title): array => ['title' => $title, 'path' => '/plans'], 'title');
        $this->assertStaleFormRefused(self::LIST.'/blocks/'.$block->getId(), static fn (string $title): array => ['value' => ['title' => $title, 'text' => 'Fiber']], 'value[title]');
        $this->assertStaleFormRefused(self::LIST.'/menu/'.$entry->getId(), static fn (string $label): array => [MenuForm::TARGET => MenuForm::LINK, MenuForm::LABEL => $label, MenuForm::ADDRESS => '/plans'], MenuForm::LABEL);
        $this->assertStaleFormRefused($head, static fn (string $title): array => ['title' => $title, 'description' => ''], 'title');
    }

    /** @return iterable<string, array{string, string}> */
    public static function addresses(): iterable
    {
        yield 'address of another page' => ['/about', 'pages.refusal.path_page'];
        yield 'address of a module section' => ['/admin/pages', 'pages.refusal.path_route'];
        yield 'address out of the format' => ['/about us', 'pages.refusal.path'];
    }

    private function hero(Page $page, string $title): PageBlock
    {
        $this->post(self::LIST.'/'.$page->getId().'/blocks/new', ['type' => 'hero', 'value' => ['title' => $title]], ['value' => ['picture' => $this->picture($title.'.png')]]);
        $hero = array_find(self::service(PageBlockRepository::class)->of($page), static fn (PageBlock $block): bool => $title === ($block->getValues()['title'] ?? null)) ?? self::fail('the hero is not added');
        self::assertNotNull(self::service(Pictures::class)->path($hero->getValues()['picture'] ?? ''), 'the picture is stored');

        return $hero;
    }

    /** @return list<?string> */
    private static function pictures(PageBlock $cards): array
    {
        return array_values(array_map(static fn (array $card): ?string => $card['picture'] ?? null, json_decode($cards->getValues()['cards'] ?? '[]', true, 3, \JSON_THROW_ON_ERROR)));
    }

    /** @return list<string> */
    private static function cells(Crawler $listing, int $row): array
    {
        return $listing->filter('tbody tr')->eq($row)->filter('td:not(.row-handle)')->each(static fn (Crawler $cell): string => trim($cell->text()));
    }
}
