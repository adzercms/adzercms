<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Tests;

use AdzerCMS\Builder\Entity\SavedBlock;
use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Builder\SavedBlocks;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Pictures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class SavedBlocksTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const STYLE = ['' => ['desktop' => ['color' => '#112233', '--visibility' => 'hidden']]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0055')]
    #[Group('ACMS-BLD-0058')]
    #[Group('ACMS-PAGE-0041')]
    #[Group('ACMS-US-0077')]
    public function testOwnerSavesBlockOfPageAndTakesItToAnotherPageOfTheSite(): void
    {
        $pictures = self::service(Pictures::class);
        $picture = $pictures->store($this->picture('hero.png'));
        [$tariffs, $about] = [$this->page('/tariffs'), $this->page('/about')];
        $values = ['title' => 'Internet', 'picture' => $picture];

        $builder = $this->builder($tariffs);
        $this->post((string) $builder->attr('data-keep'), ['name' => ' Hero of a tariff ', 'type' => 'hero', 'values' => json_encode($values), 'style' => json_encode(self::STYLE), 'window' => '1']);
        self::assertResponseIsSuccessful();
        $entry = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['Hero of a tariff', 'hero', $values, self::STYLE, true], [$entry['name'], $entry['type'], $entry['values'], $entry['style'], $entry['window']]);

        touch((string) $pictures->path($picture), (int) strtotime('-2 days'));
        self::command('adzercms:pages')->execute([]);
        self::assertNotNull($pictures->path($picture), 'a picture of a saved block stays');

        $builder = $this->builder($about);
        $saved = json_decode((string) $builder->attr('data-saved'), true);
        self::assertSame([$entry['id']], array_column($saved, 'id'), 'another page of the site shows the saved block');
        $this->client->request('GET', (string) $builder->attr('data-previews'));
        $preview = json_decode((string) $this->client->getResponse()->getContent(), true)['saved'][$entry['id']];
        $shown = (new Crawler($preview['html']))->filter('section');
        self::assertSame('Internet', $shown->filter('.site-heading')->text(), 'the library shows the saved block with its content');
        self::assertStringEndsWith('#'.$shown->attr('id').'{color:#112233}', $preview['style'], 'and with its style, a block hidden on the computer is seen there');
        $hero = array_column(json_decode((string) $builder->attr('data-types'), true), null, 'type')['hero'];
        $this->post($hero['draw'], ['stored' => json_encode($saved[0]['values']), 'first' => '1']);
        $drawn = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([$values, 'Internet'], [$drawn['values'], (new Crawler($drawn['html']))->filter('#'.$drawn['anchor'].' h1')->text()], 'the canvas takes the saved block as the server draws it');

        $this->post($saved[0]['drop']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], json_decode((string) $this->builder($about)->attr('data-saved'), true));
        self::assertNull($pictures->path($picture), 'a deleted block takes its picture');
    }

    /** @return iterable<string, array{array<string, string>, int, string, array<string, int>}> */
    public static function refusals(): iterable
    {
        yield 'no name' => [['name' => ' '], 0, 'builder.refusal.name', ['limit' => SavedBlock::NAME]];
        yield 'a type of no enabled module' => [['type' => 'retired'], 0, 'builder.refusal.document', []];
        yield 'a style out of its list' => [['style' => '{"":{"desktop":{"position":"fixed"}}}'], 0, 'pages.refusal.style', []];
        yield 'one more than the limit' => [[], SavedBlocks::LIMIT, 'builder.refusal.saved', ['limit' => SavedBlocks::LIMIT]];
    }

    /**
     * @param array<string, string> $sent
     * @param array<string, int>    $terms
     */
    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0052')]
    #[Group('ACMS-US-0077')]
    #[DataProvider('refusals')]
    public function testBlockOutOfTheRulesIsNotSaved(array $sent, int $held, string $reason, array $terms): void
    {
        $page = $this->page('/tariffs');
        for ($at = 1; $at <= $held; ++$at) {
            $this->em->persist(new SavedBlock('Block '.$at, 'text', ['title' => 'About us']));
        }
        $this->em->flush();

        $this->post((string) $this->builder($page)->attr('data-keep'), $sent + ['name' => 'About', 'type' => 'text', 'values' => '{"title":"About us"}', 'style' => '{}']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t($reason, $terms))], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertCount($held, self::service(SavedBlockRepository::class)->findAll());
    }

    private function builder(Page $page): Crawler
    {
        return $this->client->request('GET', '/admin/pages/'.$page->getId().'/builder')->filter('[data-builder]');
    }

    private function page(string $path): Page
    {
        $page = new Page('Page', $path);
        $this->em->persist($page);
        $this->em->flush();

        return $page;
    }
}
