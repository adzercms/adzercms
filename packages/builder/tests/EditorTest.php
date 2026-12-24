<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Tests;

use AdzerCMS\Builder\FreeBlock;
use AdzerCMS\Builder\Icons;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\Repository\LeadRepository;
use AdzerCMS\Pages\Entity\BlockRecord;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Repository\PageBlockRepository;
use AdzerCMS\Pages\Style\Property;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class EditorTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const SETTINGS = ['title' => 'Tariffs', 'path' => '/tariffs', 'former' => '', 'description' => '', 'published' => '1', 'menu_label' => '', 'card' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-BLD-0001')]
    #[Group('ACMS-BLD-0009')]
    #[Group('ACMS-US-0077')]
    public function testOwnerOpensPageInEditorAsVisitorSeesIt(): void
    {
        [$page, [$text, $retired]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks'], 'retired' => ['title' => 'Gone']]);

        $record = $this->client->request('GET', '/admin/pages/'.$page->getId());
        $editor = $this->client->click($record->selectLink(self::phrase(t('builder.action')))->link());
        self::assertResponseIsSuccessful();
        $builder = $editor->filter('[data-builder]');
        self::assertEquals([
            ['id' => $text->getId(), 'anchor' => 'block-'.$text->getId(), 'type' => 'text', 'label' => self::phrase(t('pages.block.text')), 'available' => true, 'question' => self::phrase(t('pages.block.drop_confirm', ['type' => self::phrase(t('pages.block.text'))])), 'values' => ['title' => 'About us', 'text' => 'We build networks'], 'style' => [], 'name' => '', 'window' => false, 'dialog' => '/admin/pages/'.$page->getId().'/builder/types/text'],
            ['id' => $retired->getId(), 'anchor' => 'block-'.$retired->getId(), 'type' => 'retired', 'label' => 'retired', 'available' => false, 'question' => self::phrase(t('pages.block.drop_confirm', ['type' => 'retired'])), 'values' => ['title' => 'Gone'], 'style' => [], 'name' => '', 'window' => false, 'dialog' => null],
        ], json_decode((string) $builder->attr('data-blocks'), true), 'the editor takes the blocks of the page in order with their values, a block of a removed module too');
        $types = array_column(json_decode((string) $builder->attr('data-types'), true), 'dialog', 'type');
        self::assertSame('/admin/pages/'.$page->getId().'/builder/types/hero', $types['hero'] ?? null, 'the panel of blocks carries the types of the enabled modules');
        self::assertArrayNotHasKey('retired', $types);

        $frame = $this->client->request('GET', (string) $builder->attr('data-frame'));
        self::assertResponseIsSuccessful();
        self::assertSame('About us', trim($frame->filter('.site-main #block-'.$text->getId().' h1')->text()), 'the canvas is the page on the site frame as the visitor sees it');
        self::assertCount(1, $frame->filter('#block-'.$text->getId().' + template[data-builder-end]'), 'the end of the blocks marks the place of new ones');
    }

    #[Group('ACMS-BLD-0002')]
    #[Group('ACMS-PAGE-0012')]
    #[Group('ACMS-US-0077')]
    public function testOwnerSavesOrderAndRemovalOfBlocksWithTheDocumentWhole(): void
    {
        $pictures = self::service(Pictures::class);
        $picture = $pictures->store($this->picture('hero.png'));
        [$page, [$text, $hero, $retired]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks'], 'hero' => ['title' => 'Internet', 'picture' => $picture], 'retired' => ['title' => 'Gone']]);
        $save = '/admin/pages/'.$page->getId().'/builder';
        $opened = (string) $this->client->request('GET', $save)->filter('[data-builder]')->attr('data-version');

        $this->post($save, ['document' => json_encode(['version' => $opened, 'settings' => self::SETTINGS, 'blocks' => [['id' => $retired->getId(), 'values' => $retired->getValues(), 'style' => []], ['id' => $text->getId(), 'values' => $text->getValues(), 'style' => []]]])]);
        self::assertResponseIsSuccessful();
        $saved = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(self::phrase(t('builder.saved')), $saved['message']);
        $stored = self::service(PageBlockRepository::class)->findBy(['page' => $page->getId()], ['position' => 'ASC']);
        self::assertSame(['retired', 'text'], array_map(static fn (PageBlock $block): string => $block->getType(), $stored), 'the document goes whole: its order, without the removed block');
        self::assertNull($pictures->path($picture), 'a removed block takes its picture');
        self::assertSame($saved['version'], $this->client->request('GET', $save)->filter('[data-builder]')->attr('data-version'), 'the editor goes on from the saved page');

        $this->post($save, ['document' => json_encode(['version' => $opened, 'settings' => self::SETTINGS, 'blocks' => [['id' => $text->getId(), 'values' => $text->getValues(), 'style' => []], ['id' => $retired->getId(), 'values' => $retired->getValues(), 'style' => []]]])]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t('builder.refusal.document'))], json_decode((string) $this->client->getResponse()->getContent(), true), 'a page changed after the editor opened is not overwritten');
        self::assertSame(['retired', 'text'], array_map(static fn (PageBlock $block): string => $block->getType(), self::service(PageBlockRepository::class)->findBy(['page' => $page->getId()], ['position' => 'ASC'])));
    }

    #[Group('ACMS-BLD-0002')]
    #[Group('ACMS-BLD-0038')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testOwnerChangesSettingsOfPageWithItsDocument(): void
    {
        [$page, [$text]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks']]);
        $pictures = self::service(Pictures::class);
        [$first, $next] = array_map(fn (string $name): string => $pictures->store($this->picture($name)), ['card.png', 'next.png']);
        $page->picture($first);
        $this->em->flush();
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $opened = $this->client->request('GET', $editor);
        $version = $opened->filter('[data-builder]')->attr('data-version');
        self::assertEquals(['card' => $first] + self::SETTINGS, $opened->filter('[data-settings] form')->form()->getValues(), 'the editor shows the settings of the page');
        $save = fn (array $settings, array $blocks): Crawler => $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => $settings + self::SETTINGS, 'blocks' => $blocks])]);

        $save(['title' => 'Plans', 'path' => 'Our plans'], []);
        self::assertResponseStatusCodeSame(422);
        $refused = json_decode((string) $this->client->getResponse()->getContent(), true);
        $reason = self::phrase(t('pages.refusal.path'));
        $fields = new Crawler($refused['settings']);
        self::assertSame([$reason, $reason, 'Plans'], [$refused['message'], $fields->filter('[name="path"] ~ .field-refusal')->text(), $fields->filter('[name="title"]')->attr('value')], 'a refused setting keeps its reason and what the owner entered');
        self::assertSame(['Tariffs', 1], [$this->reread($page)->getTitle(), self::service(PageBlockRepository::class)->count(['page' => $page->getId()])], 'a refused document is saved by no part');

        self::assertCount(1, $fields->filter('[data-picture-pick]'), 'the picture of the refused settings comes from the panel');
        self::assertNotNull($pictures->path($first), 'a refused document keeps the picture');

        $save(['title' => 'Plans', 'path' => '/plans', 'description' => 'All plans', 'menu_label' => 'Prices', 'card' => $next, 'unindexed' => '1'], [['id' => $text->getId(), 'values' => $text->getValues(), 'style' => []]]);
        self::assertResponseIsSuccessful();
        self::assertTrue(json_decode((string) $this->client->getResponse()->getContent(), true)['reopen'], 'the editor opens the saved page anew');
        $reopened = $this->client->request('GET', $editor);
        self::assertSame(self::phrase(t('builder.saved')), self::toast($reopened, 'success'));
        self::assertEquals(
            ['title' => 'Plans', 'path' => '/plans', 'former' => '/tariffs', 'description' => 'All plans', 'menu_label' => 'Prices', 'published' => '1', 'card' => $next, 'unindexed' => '1'],
            $reopened->filter('[data-settings] form')->form()->getValues(),
            'the settings are the ones of the page record: the previous path leads to the new one',
        );
        self::assertSame([$next], array_column($pictures->listed(), 'name'), 'a replaced picture takes its file on saving');

        $save([], [['id' => $text->getId(), 'values' => $text->getValues(), 'style' => []]]);
        self::assertResponseStatusCodeSame(422, 'settings changed after the editor opened are not overwritten');
    }

    #[Group('ACMS-BLD-0053')]
    #[Group('ACMS-PAGE-0042')]
    #[Group('ACMS-US-0077')]
    public function testCanvasMarksTextFieldsOfReadyBlocksAndVisitorGetsNoMarks(): void
    {
        [$page, [$points, $call]] = $this->page([
            'advantages' => ['title' => 'Why us', 'points' => json_encode([['title' => 'Fast'], ['title' => 'Near', 'text' => "In your yard\nSince 2010"]], \JSON_THROW_ON_ERROR)],
            'call' => ['text' => 'Write **us**', 'button' => 'Order', 'link' => '/tariffs'],
        ]);
        $marks = static fn (Crawler $scope): array => $scope->filter('[data-field]')->each(static fn (Crawler $element): array => [$element->attr('data-field'), $element->attr('data-field-type'), $element->text()]);
        $builder = $this->client->request('GET', '/admin/pages/'.$page->getId().'/builder')->filter('[data-builder]');

        $frame = $this->client->request('GET', (string) $builder->attr('data-frame'));
        self::assertSame([
            ['title', 'text', 'Why us'],
            ['points.0.title', 'text', 'Fast'],
            ['points.1.title', 'text', 'Near'],
            ['points.1.text', 'lines', 'In your yardSince 2010'],
        ], $marks($frame->filter('#block-'.$points->getId())), 'a text field and a cell of a list tell the canvas their place and type');
        self::assertSame([['text', 'markup', 'Write us'], ['button', 'text', 'Order']], $marks($frame->filter('#block-'.$call->getId())), 'an address is changed in the dialog');

        $draw = array_column(json_decode((string) $builder->attr('data-types'), true), 'draw', 'type')['call'];
        $this->post($draw, ['stored' => json_encode(['title' => ' Call us '])]);
        $drawn = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['title' => 'Call us'], $drawn['values'], 'the canvas takes the value as it is stored');
        self::assertSame([['title', 'text', 'Call us']], $marks(new Crawler($drawn['html'])));

        self::assertCount(0, $this->client->request('GET', '/tariffs')->filter('[data-field]'), 'the page of the visitor carries no marks');
    }

    #[Group('ACMS-BLD-0054')]
    #[Group('ACMS-BLD-0055')]
    #[Group('ACMS-BLD-0056')]
    #[Group('ACMS-PAGE-0043')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testLibraryShowsTypesByCategoryAsTheSiteDrawsThem(): void
    {
        [$page] = $this->page([]);
        $builder = $this->client->request('GET', '/admin/pages/'.$page->getId().'/builder')->filter('[data-builder]');

        self::assertSame(
            [['hero', 'content'], ['text', 'content'], ['advantages', 'content'], ['cards', 'content'], ['questions', 'content'], [FreeBlock::KEY, 'content'], ['call', 'contact'], ['lead', 'contact']],
            array_map(static fn (array $type): array => [$type['type'], $type['category']['id']], json_decode((string) $builder->attr('data-types'), true)),
            'the types go by categories, inside a category by priority',
        );

        $this->client->request('GET', (string) $builder->attr('data-previews'));
        self::assertResponseIsSuccessful();
        $previews = json_decode((string) $this->client->getResponse()->getContent(), true);
        $hero = new Crawler($previews['types']['hero']['html']);
        self::assertSame(
            [self::phrase(t('pages.field.title')), self::phrase(t('builder.library.sample')), self::phrase(t('pages.field.button'))],
            [$hero->filter('.site-heading')->text(), $hero->filter('.site-lead')->text(), $hero->filter('.button')->text()],
            'a type is drawn with a sample of its fields',
        );
        self::assertStringStartsWith('data:image/svg+xml,', (string) $hero->filter('img')->attr('src'));
        self::assertCount(3, (new Crawler($previews['types']['cards']['html']))->filter('.site-cards > li'), 'a group of rows takes several of them');
        self::assertArrayNotHasKey(FreeBlock::KEY, $previews['types'], 'a type that draws nothing keeps its icon');
    }

    #[Group('ACMS-BLD-0003')]
    #[Group('ACMS-BLD-0002')]
    #[Group('ACMS-PAGE-0012')]
    #[Group('ACMS-US-0077')]
    public function testOwnerFillsBlockInDialogAndPageTakesItsValuesOnSaving(): void
    {
        $pictures = self::service(Pictures::class);
        [$first, $next] = array_map(fn (string $name): string => $pictures->store($this->picture($name)), ['hero.png', 'next.png']);
        [$page, [$hero]] = $this->page(['hero' => ['title' => 'Internet', 'picture' => $first]]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        $block = json_decode((string) $builder->attr('data-blocks'), true)[0];

        $dialog = $this->post($block['dialog'], ['stored' => json_encode(['title' => 'Internet at home', 'picture' => $first]), 'first' => '1']);
        self::assertSame('Internet at home', $dialog->filter('input[name="value[title]"]')->attr('value'), 'the dialog shows the values the editor holds');
        self::assertSame($first, $dialog->filter('input[name="value[picture]"]')->attr('value'));
        $fill = (string) $dialog->filter('form[hx-post]')->attr('hx-post');
        $fields = ['first' => $dialog->filter('input[name="first"]')->attr('value'), 'value' => ['title' => 'Internet at home', 'picture' => $first]];

        $refused = $this->post($fill, array_replace_recursive($fields, ['value' => ['button' => 'Order', 'link' => 'ftp://example.com']]));
        self::assertSame(self::phrase(t('pages.refusal.link', ['field' => self::phrase(t('pages.field.link'))])), $refused->filter('.flash-error')->text(), 'a refused value stays in the dialog');

        $this->post($fill, array_replace_recursive($fields, ['value' => ['title' => 'Fiber at home', 'picture' => $next]]));
        self::assertResponseHeaderSame('HX-Reswap', 'none');
        $filled = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['title' => 'Fiber at home', 'picture' => $next], $filled['values']);
        self::assertSame('Fiber at home', (new Crawler($filled['html']))->filter('#'.$filled['anchor'].' h1')->text(), 'the canvas takes the block the server draws at its place');
        self::assertSame(['title' => 'Internet', 'picture' => $first], $this->reread($hero)->getValues(), 'the dialog writes nothing before saving');

        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [['id' => $hero->getId(), 'values' => $filled['values'], 'style' => []]]])]);
        self::assertResponseIsSuccessful();
        self::assertEquals($filled['values'], $this->reread($hero)->getValues(), 'saving takes the values of the dialog');
        self::assertNull($pictures->path($first), 'a replaced picture takes its file on saving');

        $version = json_decode((string) $this->client->getResponse()->getContent(), true)['version'];
        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [['id' => $hero->getId(), 'values' => ['title' => 'Fiber at home', 'picture' => 'gone.webp'], 'style' => []]]])]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t('pages.refusal.picture', ['field' => self::phrase(t('pages.field.picture'))]))], json_decode((string) $this->client->getResponse()->getContent(), true), 'saving checks the values of the document');
    }

    #[Group('ACMS-BLD-0008')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testOwnerUploadsPictureToPanelWhereDialogTakesIt(): void
    {
        $pictures = self::service(Pictures::class);
        $older = $pictures->store($this->picture('older.png'));
        touch((string) $pictures->path($older), (int) strtotime('-1 hour'));
        $held = $pictures->store($this->picture('held.png'));
        [$page] = $this->page(['hero' => ['title' => 'Internet', 'picture' => $held]]);
        $builder = $this->client->request('GET', '/admin/pages/'.$page->getId().'/builder')->filter('[data-builder]');
        self::assertSame([$held, $older], array_column(json_decode((string) $builder->attr('data-pictures'), true), 'name'), 'the panel lists the photos of the owner, new ones first');

        $upload = (string) $builder->attr('data-upload');
        $this->post($upload, [], ['files' => [$this->scratchFile('fake.png', 'not a picture')]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t('core.photo.type', ['name' => 'fake.png']))], json_decode((string) $this->client->getResponse()->getContent(), true));

        $this->post($upload, [], ['files' => [$this->picture('next.png')]]);
        self::assertResponseIsSuccessful();
        [$entry] = json_decode((string) $this->client->getResponse()->getContent(), true)['data'];
        self::assertNotNull($pictures->path($entry['name']), 'an upload goes to the photos of the owner at once');
        $this->client->request('GET', $entry['src']);
        self::assertResponseHeaderSame('Content-Type', 'image/webp');

        $block = json_decode((string) $builder->attr('data-blocks'), true)[0];
        $dialog = $this->post($block['dialog'], ['stored' => json_encode($block['values'])]);
        self::assertSame([0, 1], [$dialog->filter('input[type="file"]')->count(), $dialog->filter('[data-picture-pick]')->count()], 'the picture of the dialog comes from the panel');
    }

    #[Group('ACMS-BLD-0003')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testOwnerPlacesBlockOfPanelAndSavingNumbersIt(): void
    {
        [$page, [$text]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks']]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = (string) $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');
        $call = ['id' => null, 'type' => 'call', 'values' => ['title' => 'Connect today', 'button' => 'Request', 'link' => '#lead'], 'style' => []];
        $kept = ['id' => $text->getId(), 'type' => 'text', 'values' => $text->getValues(), 'style' => []];

        $refusals = [
            self::phrase(t('builder.refusal.document')) => ['type' => 'retired'] + $call,
            self::phrase(t('pages.refusal.link', ['field' => self::phrase(t('pages.field.link'))])) => ['values' => ['link' => 'ftp://example.com']] + $call,
        ];
        foreach ($refusals as $reason => $entry) {
            $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [$entry, $kept]])]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['message' => $reason], json_decode((string) $this->client->getResponse()->getContent(), true), 'a new block takes the types of the enabled modules and the check of its values');
        }

        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [$call, $kept]])]);
        self::assertResponseIsSuccessful();
        $stored = self::service(PageBlockRepository::class)->findBy(['page' => $page->getId()], ['position' => 'ASC']);
        self::assertSame(['call', 'text'], array_map(static fn (PageBlock $block): string => $block->getType(), $stored), 'a new block takes its place in the document');
        self::assertEquals($call['values'], $stored[0]->getValues());
        self::assertSame(array_map(static fn (PageBlock $block): array => ['id' => $block->getId(), 'anchor' => 'block-'.$block->getId()], $stored), json_decode((string) $this->client->getResponse()->getContent(), true)['blocks'], 'saving gives the blocks their numbers');
    }

    #[Group('ACMS-BLD-0006')]
    #[Group('ACMS-PAGE-0024')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testOwnerStylesBlockByScreenWidthAndSavingKeepsItsRules(): void
    {
        [$page, [$text]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks']]);
        $text->restyle(['' => ['desktop' => ['color' => '#112233']]]);
        $this->em->flush();
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        self::assertSame(['' => ['desktop' => ['color' => '#112233']]], json_decode((string) $builder->attr('data-blocks'), true)[0]['style'], 'the editor takes the style of the block');
        $panel = array_merge(...array_map(static fn (array $sector): array => array_column($sector['properties'], 'property'), json_decode((string) $builder->attr('data-style'), true)));
        self::assertEqualsCanonicalizing(array_map(static fn (Property $property): string => $property->value, Property::cases()), $panel, 'the panel of style carries the list of block style once');

        $style = ['' => ['desktop' => ['color' => '#445566'], 'phone' => ['padding-top' => '1rem']]];
        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [['id' => $text->getId(), 'values' => $text->getValues(), 'style' => $style]]])]);
        self::assertResponseIsSuccessful();
        self::assertEquals($style, $this->reread($text)->getStyle(), 'saving takes the rules of every screen width');

        $version = json_decode((string) $this->client->getResponse()->getContent(), true)['version'];
        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [['id' => $text->getId(), 'values' => $text->getValues(), 'style' => ['' => ['desktop' => ['position' => 'fixed']]]]]])]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t('pages.refusal.style'))], json_decode((string) $this->client->getResponse()->getContent(), true), 'saving checks the style against its list');
        self::assertEquals($style, $this->reread($text)->getStyle());
    }

    #[Group('ACMS-BLD-0070')]
    #[Group('ACMS-PAGE-0049')]
    #[Group('ACMS-PAGE-0050')]
    #[Group('ACMS-PAGE-0051')]
    #[Group('ACMS-FLOW-0022')]
    #[Group('ACMS-US-0077')]
    public function testOwnerNamesBlocksAndMakesOneTheWindowALinkOpens(): void
    {
        [$page, [$text]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks']]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');
        $kept = ['id' => $text->getId(), 'values' => $text->getValues(), 'style' => [], 'name' => 'promo', 'window' => true];
        $call = ['id' => null, 'type' => 'call', 'values' => ['title' => 'Connect', 'button' => 'Promo', 'link' => '#promo'], 'style' => [], 'name' => 'connect-now', 'window' => false];
        $save = fn (?string $version, array $blocks): Crawler => $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => $blocks])]);

        $refusals = [
            'promo' => t('pages.refusal.anchor_taken', ['name' => 'promo']),
            'lead' => t('pages.refusal.anchor', ['name' => 'lead', 'limit' => BlockRecord::ANCHOR]),
            'block-7' => t('pages.refusal.anchor', ['name' => 'block-7', 'limit' => BlockRecord::ANCHOR]),
            'Our prices' => t('pages.refusal.anchor', ['name' => 'Our prices', 'limit' => BlockRecord::ANCHOR]),
        ];
        foreach ($refusals as $name => $reason) {
            $save($version, [$kept, ['name' => $name] + $call]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['message' => self::phrase($reason)], json_decode((string) $this->client->getResponse()->getContent(), true));
        }

        $save($version, [$kept, $call]);
        self::assertResponseIsSuccessful();
        $saved = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['promo', 'connect-now'], array_column($saved['blocks'], 'anchor'));
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        self::assertSame($saved['version'], $builder->attr('data-version'));
        self::assertSame([['promo', true], ['connect-now', false]], array_map(static fn (array $block): array => [$block['name'], $block['window']], json_decode((string) $builder->attr('data-blocks'), true)));
        $frame = $this->client->request('GET', (string) $builder->attr('data-frame'));
        self::assertSame(['connect-now', 'promo'], $frame->filter('.site-main > section[id]')->each(static fn (Crawler $block): ?string => $block->attr('id')), 'the canvas takes a window as a block without its dialog');

        $site = $this->client->request('GET', '/tariffs');
        self::assertSame(['#promo', 'About us'], [$site->filter('#connect-now a.button')->attr('href'), $site->filter('dialog.site-window #promo .site-heading')->text()]);

        $save($saved['version'], [['name' => '', 'window' => false] + $kept]);
        self::assertResponseIsSuccessful();
        self::assertSame(['block-'.$text->getId(), 0], [$this->client->request('GET', '/tariffs')->filter('.site-text')->attr('id'), $this->client->getCrawler()->filter('dialog.site-window')->count()], 'a block without a name goes by its number');
    }

    #[Group('ACMS-BLD-0004')]
    #[Group('ACMS-BLD-0005')]
    #[Group('ACMS-BLD-0050')]
    #[Group('ACMS-BLD-0074')]
    #[Group('ACMS-PAGE-0018')]
    #[Group('ACMS-PAGE-0060')]
    #[Group('ACMS-US-0077')]
    public function testOwnerBuildsFreeBlockOfElementsTheSiteShowsAsMarkupOfTheServer(): void
    {
        $picture = self::service(Pictures::class)->store($this->picture('fiber.png'));
        [$page, [$text]] = $this->page(['text' => ['title' => 'About us', 'text' => 'We build networks']]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        $free = array_column(json_decode((string) $builder->attr('data-types'), true), null, 'type')[FreeBlock::KEY];
        self::assertNull($free['dialog'], 'a free block takes no dialog of values');
        $equipment = fn (string $address): array => $this->client->request('GET', $address)->filter('head [href*="/builder/free"], head [src*="/builder/free"]')->each(static fn (Crawler $part): string => $part->nodeName());
        self::assertSame([], $equipment('/tariffs'), 'a page without a free block goes without its styles');
        self::assertSame(['link', 'script'], $equipment((string) $builder->attr('data-frame')), 'the canvas takes the styles of a block the owner may add');

        $this->post($free['draw'], ['stored' => '{}', 'first' => '1']);
        $drawn = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $drawn['values']);
        $empty = new Crawler($drawn['html']);
        self::assertSame([1, 0], [$empty->filter('#'.$drawn['anchor'].'.site-free')->count(), $empty->filter('.site-free-body > *')->count()], 'a new free block comes empty');

        $tree = [
            ['kind' => 'text', 'key' => 'intro', 'paragraphs' => [
                [['text' => 'Fiber '], ['text' => 'to every flat', 'bold' => true, 'italic' => true]],
                [['text' => 'Tariffs', 'link' => '/tariffs'], ['text' => ', '], ['text' => 'mail', 'link' => 'mailto:hi@example.com'], ['text' => ', '], ['text' => 'call', 'link' => 'tel:+79001112233']],
            ]],
            ['kind' => 'box', 'key' => 'side', 'items' => [
                ['kind' => 'picture', 'key' => 'photo', 'name' => $picture, 'alt' => 'Fiber'],
                ['kind' => 'line', 'key' => 'rule'],
                ['kind' => 'circle', 'key' => 'mark'],
                ['kind' => 'button', 'key' => 'call', 'label' => 'Write', 'link' => 'https://t.me/fiber'],
            ]],
        ];
        $style = ['intro' => ['desktop' => ['color' => '#112233']], 'call' => ['phone' => ['width' => '100%']]];
        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [
            ['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => $style],
            ['id' => $text->getId(), 'values' => $text->getValues(), 'style' => []],
        ]])]);
        self::assertResponseIsSuccessful();
        [$block] = self::service(PageBlockRepository::class)->findBy(['page' => $page->getId()], ['position' => 'ASC']);
        self::assertSame([FreeBlock::KEY, $tree, $style], [$block->getType(), json_decode($block->getValues()[FreeBlock::ELEMENTS], true), $block->getStyle()], 'saving keeps the tree of elements and their style');

        $this->client->request('GET', '/admin/pages/blocks/'.$block->getId());
        self::assertResponseStatusCodeSame(404, 'the page record has no dialog for the tree');

        self::assertSame(['link', 'script'], $equipment('/tariffs'), 'a page with a free block takes its styles and its script');
        $site = $this->client->getCrawler();
        $shown = $site->filter('#block-'.$block->getId());
        self::assertSame('<p>Fiber <strong><em>to every flat</em></strong></p><p><a href="/tariffs">Tariffs</a>, <a href="mailto:hi@example.com">mail</a>, <a href="tel:+79001112233">call</a></p>', $shown->filter('.prose[data-element="intro"]')->html());
        self::assertSame(
            [['img', 'photo', 'Fiber', 'lazy'], ['hr', 'rule', null, null], ['div', 'mark', null, null], ['a', 'call', null, null]],
            $shown->filter('[data-element="side"] > *')->each(static fn (Crawler $element): array => [$element->nodeName(), $element->attr('data-element'), $element->attr('alt'), $element->attr('loading')]),
            'a box holds its elements in order',
        );
        self::assertCount(1, $shown->filter('.site-free-circle[data-element="mark"]'), 'a figure takes its look of the theme');
        self::assertSame($picture, basename((string) $shown->filter('img')->attr('src')));
        self::assertSame(['https://t.me/fiber', '_blank', 'Write'], [$shown->filter('a.button')->attr('href'), $shown->filter('a.button')->attr('target'), $shown->filter('a.button')->text()]);
        self::assertStringContainsString('#block-'.$block->getId().' [data-element=intro]{color:#112233}', $site->filter('head style')->text(), 'an element takes its style by its key');
    }

    #[Group('ACMS-BLD-0046')]
    #[Group('ACMS-BLD-0047')]
    #[Group('ACMS-BLD-0048')]
    #[Group('ACMS-US-0077')]
    public function testVisitorFollowsLinksOfFreeBlockElementsAndEnlargesItsPicture(): void
    {
        $picture = self::service(Pictures::class)->store($this->picture('fiber.png'));
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = (string) $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');
        $tree = [
            ['kind' => 'text', 'key' => 'intro', 'paragraphs' => [[['text' => 'Tariffs', 'link' => '/tariffs', 'tab' => true]]]],
            ['kind' => 'button', 'key' => 'chat', 'label' => 'Write', 'link' => 'https://t.me/fiber', 'tab' => false],
            ['kind' => 'picture', 'key' => 'photo', 'name' => $picture, 'link' => 'https://fiber.example.com'],
            ['kind' => 'picture', 'key' => 'map', 'name' => $picture, 'alt' => 'Map', 'zoom' => true],
            ['kind' => 'rectangle', 'key' => 'banner', 'link' => 'https://fiber.example.com/plans'],
            ['kind' => 'box', 'key' => 'order', 'link' => '#lead', 'items' => [['kind' => 'picture', 'key' => 'sign', 'name' => $picture]]],
        ];
        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseIsSuccessful();

        $shown = $this->client->request('GET', '/tariffs')->filter('.site-free-body');
        self::assertSame(
            [
                ['/tariffs', '_blank', null, null, 0],
                ['https://t.me/fiber', null, null, null, 0],
                ['https://fiber.example.com', '_blank', null, 'https://fiber.example.com', 1],
                [$shown->filter('[data-element="map"]')->attr('src'), null, '', null, 1],
                ['https://fiber.example.com/plans', '_blank', null, 'https://fiber.example.com/plans', 0],
                ['#lead', null, null, null, 1],
            ],
            $shown->filter('a')->each(static fn (Crawler $link): array => [$link->attr('href'), $link->attr('target'), $link->attr('data-zoom'), $link->attr('aria-label'), $link->filter('img')->count()]),
        );
    }

    #[Group('ACMS-BLD-0060')]
    #[Group('ACMS-BLD-0061')]
    #[Group('ACMS-CORE-0028')]
    #[Group('ACMS-US-0077')]
    public function testVisitorWatchesVideosOfFreeBlockInPlayersOfTheirSites(): void
    {
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = (string) $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');
        $clip = str_repeat('9b7eeb01', 4);
        $players = [
            'https://vkvideo.ru/video-22822305_456241864' => 'https://vkvideo.ru/video_ext.php?oid=-22822305&id=456241864',
            'https://vk.com/clip12_34?list=ln-ab' => 'https://vkvideo.ru/video_ext.php?oid=12&id=34',
            'https://vkvideo.ru/playlist/-1_4/video-1_5' => 'https://vkvideo.ru/video_ext.php?oid=-1&id=5',
            'https://vk.ru/video_ext.php?oid=-1&id=2&hd=2&hash=ab12' => 'https://vkvideo.ru/video_ext.php?oid=-1&id=2&hash=ab12',
            "https://rutube.ru/video/$clip/" => "https://rutube.ru/play/embed/$clip/?p=",
            "https://rutube.ru/shorts/$clip/?r=wd" => "https://rutube.ru/play/embed/$clip/?p=",
            "https://rutube.ru/video/private/$clip/?p=IB-_7Q" => "https://rutube.ru/play/embed/$clip/?p=IB-_7Q",
            "https://rutube.ru/play/embed/$clip?t=6&p=Kq" => "https://rutube.ru/play/embed/$clip/?p=Kq",
        ];
        $tree = array_map(static fn (string $address, int $at): array => ['kind' => 'video', 'key' => 'v'.$at, 'address' => $address], array_keys($players), array_keys(array_values($players)));
        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseIsSuccessful();

        $shown = $this->client->request('GET', '/tariffs');
        self::assertSame(
            array_map(static fn (string $player): array => [$player, 'lazy'], array_values($players)),
            $shown->filter('.site-free-video[data-element] > iframe')->each(static fn (Crawler $player): array => [$player->attr('src'), $player->attr('loading')]),
        );
        self::assertMatchesRegularExpression('~frame-src [^;]*https://vkvideo\.ru https://rutube\.ru~', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'), 'the browser opens the players');
    }

    #[Group('ACMS-BLD-0062')]
    #[Group('ACMS-BLD-0063')]
    #[Group('ACMS-BLD-0046')]
    #[Group('ACMS-US-0077')]
    public function testVisitorSeesIconsOfFreeBlockFromTheListOfTheEditor(): void
    {
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        $listed = $builder->filter('[data-emblem]')->each(static fn (Crawler $icon): array => [$icon->attr('data-emblem'), $icon->filter('svg > *')->count() > 0, str_starts_with((string) $icon->attr('aria-label'), 'builder.')]);
        self::assertSame(array_map(static fn (string $name): array => [$name, true, false], Icons::NAMES), $listed, 'an icon of the list has its drawing and its name');

        $tree = [
            ['kind' => 'icon', 'key' => 'mark', 'icon' => 'star'],
            ['kind' => 'icon', 'key' => 'call', 'icon' => 'phone', 'link' => 'tel:+79001112233'],
        ];
        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseIsSuccessful();

        $drawings = array_map(static fn (string $name): string => $builder->filter('[data-emblem="'.$name.'"]')->html(), ['star', 'phone']);
        self::assertSame(
            [['div', 'mark', null, $drawings[0]], ['a', 'call', 'tel:+79001112233', $drawings[1]]],
            $this->client->request('GET', '/tariffs')->filter('.site-free-icon')->each(static fn (Crawler $icon): array => [$icon->nodeName(), $icon->attr('data-element'), $icon->attr('href'), $icon->html()]),
        );
    }

    #[Group('ACMS-BLD-0066')]
    #[Group('ACMS-BLD-0067')]
    #[Group('ACMS-BLD-0068')]
    #[Group('ACMS-BLD-0069')]
    #[Group('ACMS-UI-0049')]
    #[Group('ACMS-US-0077')]
    public function testVisitorLeafsGalleryAndReadsHintOfFreeBlock(): void
    {
        [$page] = $this->page([]);
        [$front, $yard, $plan] = array_map(fn (string $name): string => self::service(Pictures::class)->store($this->picture($name)), ['front.png', 'yard.png', 'plan.png']);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        $sources = array_column(json_decode((string) $builder->attr('data-pictures'), true), 'src', 'name');
        $gallery = ['kind' => 'gallery', 'key' => 'photos', 'pictures' => [['name' => $front, 'caption' => 'The "Front"'], ['name' => $yard]], 'interval' => FreeBlock::INTERVALS[0], 'zoom' => true];
        $draw = array_column(json_decode((string) $builder->attr('data-types'), true), 'draw', 'type')[FreeBlock::KEY];
        $this->post($draw, ['stored' => json_encode([FreeBlock::ELEMENTS => json_encode([$gallery])])]);
        self::assertResponseIsSuccessful();
        $drawn = new Crawler(json_decode((string) $this->client->getResponse()->getContent(), true)['html']);
        self::assertCount(2, $drawn->filter('[data-element="photos"] [data-strip] > li'), 'the canvas takes the gallery the server draws');

        $tree = [
            $gallery,
            ['kind' => 'gallery', 'key' => 'single', 'pictures' => [['name' => $plan]]],
            ['kind' => 'hint', 'key' => 'terms', 'icon' => 'info', 'text' => 'Within a day', 'picture' => $plan],
            ['kind' => 'hint', 'key' => 'map', 'icon' => 'map-pin', 'picture' => $plan],
        ];
        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseIsSuccessful();
        self::assertNotNull(self::service(Pictures::class)->path($yard), 'a picture of a gallery stays with the page');

        $shown = $this->client->request('GET', '/tariffs');
        $photos = $shown->filter('[data-element="photos"]');
        self::assertSame((string) FreeBlock::INTERVALS[0], $photos->attr('data-interval'));
        self::assertSame(
            [[$sources[$front], $sources[$front], 'The "Front"', null, 'The "Front"'], [$sources[$yard], $sources[$yard], '', self::phrase(t('theme.zoom')), '']],
            $photos->filter('[data-strip] > li')->each(static fn (Crawler $slide): array => [$slide->filter('a[data-zoom]')->attr('href'), $slide->filter('img')->attr('src'), $slide->filter('img')->attr('alt'), $slide->filter('a')->attr('aria-label'), implode('', $slide->filter('p')->each(static fn (Crawler $caption): string => $caption->text()))]),
        );
        self::assertSame([['-1', '1'], ['true', 'false']], [$photos->filter('[data-step]')->extract(['data-step']), $photos->filter('[data-dot]')->extract(['aria-current'])]);
        self::assertSame([1, 0, null], [$shown->filter('[data-element="single"] img')->count(), $shown->filter('[data-element="single"] :is(a, button)')->count(), $shown->filter('[data-element="single"]')->attr('data-interval')], 'one picture needs no leafing');
        self::assertSame(
            [['Within a day', 'Within a day', [$sources[$plan]]], [self::phrase(t('builder.element.hint')), '', [$sources[$plan]]]],
            $shown->filter('.site-free-hint')->each(static fn (Crawler $hint): array => [$hint->attr('aria-label'), trim($hint->filter('[popover]')->text()), $hint->filter('[popover] img')->extract(['src'])]),
        );
    }

    #[Group('ACMS-BLD-0064')]
    #[Group('ACMS-LEAD-0023')]
    #[Group('ACMS-CORE-1092')]
    #[Group('ACMS-US-0040')]
    #[Group('ACMS-US-0077')]
    public function testVisitorSendsRequestByFormOfFreeBlock(): void
    {
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $builder = $this->client->request('GET', $editor)->filter('[data-builder]');
        self::assertContains(['kind' => 'lead', 'label' => self::phrase(t('builder.element.lead')), 'offered' => true], json_decode((string) $builder->attr('data-elements'), true), 'the module of requests offers its form');
        $tree = [['kind' => 'lead', 'key' => 'order', 'topic' => 'Fiber'], ['kind' => 'lead', 'key' => 'any']];
        $this->post($editor, ['document' => json_encode(['version' => $builder->attr('data-version'), 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        $shown = $this->client->request('GET', '/tariffs')->filter('[data-element] [data-lead-form]');
        self::assertSame([], $this->client->getResponse()->headers->getCookies(), 'a page with a form opens no session');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'), 'shared caches keep a page with a form');
        self::assertSame(['Fiber', null], $shown->each(static fn (Crawler $form): ?string => $form->filter('input[name="'.Intake::TOPIC.'"]')->extract(['value'])[0] ?? null));
        $form = $shown->first();
        self::assertSame(['', 0], [$form->filter('[data-lead-guard]')->html(), $form->filter('[name="'.CsrfGuard::FIELD.'"]')->count()], 'the session part of the form waits for the visitor');

        $guard = $this->fragment((string) $form->attr('data-window'), '/tariffs')->filter('[data-lead-guard] input')->each(static fn (Crawler $field): array => [$field->attr('name'), (string) $field->attr('value')]);
        $fields = [Intake::PHONE => '79990000002', Intake::TOPIC => 'Fiber'] + array_column($guard, 1, 0);
        $refused = $this->client->request('POST', (string) $form->filter('form')->attr('hx-post'), [Intake::PHONE => '12'] + $fields, server: ['HTTP_HX-Request' => 'true'])->filter((string) $form->attr('hx-select'));
        self::assertSame(['Fiber', 1], [$refused->filter('input[name="'.Intake::TOPIC.'"]')->attr('value'), $refused->filter('.field-refusal')->count()], 'a refusal comes with the form at its place');
        $taken = $this->client->request('POST', (string) $form->filter('form')->attr('hx-post'), $fields, server: ['HTTP_HX-Request' => 'true'])->filter((string) $form->attr('hx-select'));
        self::assertStringContainsString(self::phrase(t('leads.window.taken')), $taken->text(), 'the acceptance takes the place of the form');
        $lead = self::service(LeadRepository::class)->findOneBy([]) ?? self::fail('the request is not filed');
        self::assertSame(['Fiber', '79990000002', '/tariffs'], [$lead->getTopic(), $lead->getPhone(), $lead->getPage()]);
    }

    #[Group('ACMS-BLD-0059')]
    #[Group('ACMS-PAGE-0006')]
    #[Group('ACMS-US-0077')]
    public function testFirstHeadingOfFreeBlockIsTheHeadingOfThePage(): void
    {
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = (string) $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');
        $line = static fn (string $key, ?int $level, string ...$lines): array => ['kind' => 'text', 'key' => $key, 'paragraphs' => array_map(static fn (string $text): array => [['text' => $text]], $lines)] + (null === $level ? [] : ['level' => $level]);
        $free = static fn (array $tree): array => ['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []];
        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [
            $free([$line('lead', 2, 'Internet'), $line('empty', 1), ['kind' => 'box', 'key' => 'side', 'items' => [$line('name', 1, 'Fiber', 'to every flat')]], $line('phone', 1, 'Fiber'), $line('note', 3, 'Terms'), $line('text', null, 'We build networks')]),
            $free([$line('next', 1, 'Tariffs')]),
        ]])]);
        self::assertResponseIsSuccessful();

        $shown = $this->client->request('GET', '/tariffs');
        self::assertSame(
            [['h2', 'site-heading site-heading-2', 'Internet'], ['h1', 'site-heading site-heading-1', 'Fiber<br>to every flat'], ['h2', 'site-heading site-heading-1', 'Fiber'], ['h3', 'site-heading site-heading-3', 'Terms'], ['h2', 'site-heading site-heading-1', 'Tariffs']],
            $shown->filter('.site-main :is(h1, h2, h3)')->each(static fn (Crawler $heading): array => [$heading->nodeName(), $heading->attr('class'), $heading->html()]),
            'one heading of the first level names the page in place of its title, the others keep its look',
        );
        self::assertSame(['empty', 'text'], $shown->filter('.prose')->each(static fn (Crawler $text): ?string => $text->attr('data-element')), 'an empty heading leaves the outline');
    }

    /** @param list<array<string, mixed>> $tree */
    #[Group('ACMS-BLD-0005')]
    #[Group('ACMS-BLD-0046')]
    #[Group('ACMS-BLD-0047')]
    #[Group('ACMS-BLD-0048')]
    #[Group('ACMS-BLD-0066')]
    #[Group('ACMS-BLD-0068')]
    #[DataProvider('trees')]
    public function testFreeBlockTakesOnlyElementsAttributesLinksAndPicturesOfItsLists(array $tree, string $reason): void
    {
        [$page] = $this->page([]);
        $editor = '/admin/pages/'.$page->getId().'/builder';
        $version = (string) $this->client->request('GET', $editor)->filter('[data-builder]')->attr('data-version');

        $this->post($editor, ['document' => json_encode(['version' => $version, 'settings' => self::SETTINGS, 'blocks' => [['id' => null, 'type' => FreeBlock::KEY, 'values' => [FreeBlock::ELEMENTS => json_encode($tree)], 'style' => []]]])]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t($reason, ['link' => 'javascript:alert(1)']))], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame([], self::service(PageBlockRepository::class)->findBy(['page' => $page->getId()]));
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function trees(): iterable
    {
        yield 'an element out of the list' => [[['kind' => 'map', 'key' => 'office']], 'builder.refusal.element'];
        yield 'an attribute out of the list' => [[['kind' => 'button', 'key' => 'call', 'label' => 'Write', 'link' => '/', 'onclick' => 'steal()']], 'builder.refusal.element'];
        yield 'a level out of the list' => [[['kind' => 'text', 'key' => 'intro', 'paragraphs' => [], 'level' => 4]], 'builder.refusal.element'];
        yield 'a key twice' => [[['kind' => 'line', 'key' => 'rule'], ['kind' => 'box', 'key' => 'side', 'items' => [['kind' => 'line', 'key' => 'rule']]]], 'builder.refusal.element'];
        yield 'a key a style rule does not take' => [[['kind' => 'line', 'key' => 'Rule 1']], 'builder.refusal.element'];
        yield 'a link of another scheme' => [[['kind' => 'text', 'key' => 'intro', 'paragraphs' => [[['text' => 'Win', 'link' => 'javascript:alert(1)']]]]], 'builder.refusal.link'];
        yield 'a tab without a link' => [[['kind' => 'box', 'key' => 'side', 'items' => [], 'tab' => true]], 'builder.refusal.element'];
        yield 'a picture enlarged and with a link' => [[['kind' => 'picture', 'key' => 'photo', 'name' => 'gone.webp', 'link' => '/', 'zoom' => true]], 'builder.refusal.element'];
        yield 'a link of text inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'box', 'key' => 'note', 'items' => [['kind' => 'text', 'key' => 'intro', 'paragraphs' => [[['text' => 'Win', 'link' => '/']]]]]]]]], 'builder.refusal.nested'];
        yield 'an enlarged picture inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'picture', 'key' => 'photo', 'name' => 'gone.webp', 'zoom' => true]]]], 'builder.refusal.nested'];
        yield 'a video of another site' => [[['kind' => 'video', 'key' => 'clip', 'address' => 'https://vkvideo.ru.example.com/video-1_2']], 'builder.refusal.video'];
        yield 'a video inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'video', 'key' => 'clip', 'address' => 'https://vkvideo.ru/video-1_2']]]], 'builder.refusal.nested'];
        yield 'a request form inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'lead', 'key' => 'order']]]], 'builder.refusal.nested'];
        yield 'an icon out of the list' => [[['kind' => 'icon', 'key' => 'mark', 'icon' => '../blocks/free.html.twig']], 'builder.refusal.element'];
        yield 'a gallery without pictures' => [[['kind' => 'gallery', 'key' => 'photos', 'pictures' => []]], 'builder.refusal.gallery'];
        yield 'a gallery picture out of the photos' => [[['kind' => 'gallery', 'key' => 'photos', 'pictures' => [['name' => 'gone.webp']]]], 'builder.refusal.picture'];
        yield 'an attribute of a gallery picture out of the list' => [[['kind' => 'gallery', 'key' => 'photos', 'pictures' => [['name' => 'gone.webp', 'link' => '/']]]], 'builder.refusal.element'];
        yield 'an autoplay out of the list' => [[['kind' => 'gallery', 'key' => 'photos', 'pictures' => [], 'interval' => 1]], 'builder.refusal.element'];
        yield 'a gallery inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'gallery', 'key' => 'photos', 'pictures' => []]]]], 'builder.refusal.nested'];
        yield 'an empty hint' => [[['kind' => 'hint', 'key' => 'terms', 'icon' => 'info', 'text' => ' ']], 'builder.refusal.hint'];
        yield 'a hint icon out of the list' => [[['kind' => 'hint', 'key' => 'terms', 'icon' => 'gone', 'text' => 'Terms']], 'builder.refusal.element'];
        yield 'a hint picture out of the photos' => [[['kind' => 'hint', 'key' => 'terms', 'icon' => 'info', 'picture' => 'gone.webp']], 'builder.refusal.picture'];
        yield 'a hint inside a box with a link' => [[['kind' => 'box', 'key' => 'side', 'link' => '/', 'items' => [['kind' => 'hint', 'key' => 'terms', 'icon' => 'info', 'text' => 'Terms']]]], 'builder.refusal.nested'];
        yield 'a picture out of the photos' => [[['kind' => 'picture', 'key' => 'photo', 'name' => 'gone.webp']], 'builder.refusal.picture'];
    }

    /**
     * @param array<string, array<string, string>> $blocks
     *
     * @return array{Page, list<PageBlock>}
     */
    private function page(array $blocks): array
    {
        $page = new Page('Tariffs', '/tariffs');
        $page->edit('Tariffs', '/tariffs', null, true, null);
        $this->em->persist($page);
        $placed = [];
        foreach ($blocks as $type => $values) {
            $placed[] = $block = new PageBlock($page, $type, $values);
            $block->place(\count($placed));
            $this->em->persist($block);
        }
        $this->em->flush();

        return [$page, $placed];
    }
}
