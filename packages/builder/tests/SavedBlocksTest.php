<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Tests;

use AdzerCMS\Builder\Entity\Project;
use AdzerCMS\Builder\Entity\ProjectPage;
use AdzerCMS\Builder\Entity\SavedBlock;
use AdzerCMS\Builder\ProjectAlbums;
use AdzerCMS\Builder\Projects;
use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Builder\SavedBlocks;
use AdzerCMS\Core\Entity\User;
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

    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0055')]
    #[Group('ACMS-BLD-0058')]
    #[Group('ACMS-PAGE-0041')]
    #[Group('ACMS-US-0077')]
    public function testOwnerSavesBlockOfPageAndTakesItToAnotherPageOfTheSite(): void
    {
        $this->admin();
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

    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0008')]
    #[Group('ACMS-US-0078')]
    public function testSavedBlocksOfProjectGoToItsPagesOnly(): void
    {
        $user = $this->record('79990000002');
        $this->client->loginUser($user);
        [$fiber, $other] = [$this->home($user, 'Fiber'), $this->home($user, 'Other')];
        $album = self::service(ProjectAlbums::class)->of($fiber->getProject());
        $picture = $album->store($this->picture('fiber.png'));
        $this->em->persist(new SavedBlock(null, 'Block of the site', 'text', ['title' => 'About us']));
        $this->em->flush();

        $builder = $this->editor($fiber);
        self::assertSame([], json_decode((string) $builder->attr('data-saved'), true), 'the blocks of the site stay on the site');
        $this->post((string) $builder->attr('data-keep'), ['name' => 'Hero', 'type' => 'hero', 'values' => json_encode(['title' => 'Fiber', 'picture' => $picture]), 'style' => '{}']);
        self::assertResponseIsSuccessful();
        $entry = json_decode((string) $this->client->getResponse()->getContent(), true);
        touch((string) $album->path($picture), (int) strtotime('-2 days'));
        self::command('adzercms:builder')->execute([]);
        self::assertNotNull($album->path($picture), 'a picture of a saved block of the project stays');

        self::assertSame([], json_decode((string) $this->editor($other)->attr('data-saved'), true), 'another project does not show the block');
        $this->post(str_replace('/projects/'.$fiber->getProject()->getId().'/pages/'.$fiber->getId().'/', '/projects/'.$other->getProject()->getId().'/pages/'.$other->getId().'/', $entry['drop']));
        self::assertResponseStatusCodeSame(404, 'a block is deleted from its project only');
    }

    /** @return iterable<string, array{array<string, string>, int, string, array<string, int>}> */
    public static function refusals(): iterable
    {
        yield 'no name' => [['name' => ' '], 0, 'builder.refusal.name', ['limit' => SavedBlock::NAME]];
        yield 'a type of no enabled module' => [['type' => 'retired'], 0, 'builder.refusal.document', []];
        yield 'a style out of its list' => [['style' => '{"":{"desktop":{"position":"fixed"}}}'], 0, 'pages.refusal.style', []];
        yield 'one more than the limit' => [[], SavedBlocks::LIMIT, 'builder.refusal.saved', ['limit' => SavedBlocks::LIMIT]];
        yield 'over the size of a project' => [['values' => '{"title":"About us","text":"'.str_repeat('a', Projects::SIZE * 1048576).'"}'], 0, 'builder.refusal.size', ['megabytes' => Projects::SIZE]];
    }

    /**
     * @param array<string, string> $sent
     * @param array<string, int>    $terms
     */
    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0052')]
    #[Group('ACMS-BLD-0020')]
    #[Group('ACMS-US-0078')]
    #[DataProvider('refusals')]
    public function testBlockOutOfTheRulesIsNotSaved(array $sent, int $held, string $reason, array $terms): void
    {
        $user = $this->record('79990000002');
        $this->client->loginUser($user);
        $home = $this->home($user, 'Fiber');
        for ($at = 1; $at <= $held; ++$at) {
            $this->em->persist(new SavedBlock($home->getProject(), 'Block '.$at, 'text', ['title' => 'About us']));
        }
        $this->em->flush();

        $this->post((string) $this->editor($home)->attr('data-keep'), $sent + ['name' => 'About', 'type' => 'text', 'values' => '{"title":"About us"}', 'style' => '{}']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t($reason, $terms))], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertCount($held, self::service(SavedBlockRepository::class)->findAll());
    }

    private function builder(Page $page): Crawler
    {
        return $this->client->request('GET', '/admin/pages/'.$page->getId().'/builder')->filter('[data-builder]');
    }

    private function editor(ProjectPage $page): Crawler
    {
        return $this->client->request('GET', '/builder/projects/'.$page->getProject()->getId().'/pages/'.$page->getId().'/editor')->filter('[data-builder]');
    }

    private function page(string $path): Page
    {
        $page = new Page('Page', $path);
        $this->em->persist($page);
        $this->em->flush();

        return $page;
    }

    private function home(User $owner, string $name): ProjectPage
    {
        $project = new Project($owner, $name);
        $home = new ProjectPage($project, $name, '/');
        $this->em->persist($project);
        $this->em->persist($home);
        $this->em->flush();

        return $home;
    }
}
