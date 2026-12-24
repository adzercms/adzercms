<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Tests;

use AdzerCMS\Builder\Entity\SavedBlock;
use AdzerCMS\Builder\ProjectLimits;
use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectPage;
use AdzerCMS\BuilderProjects\ProjectAlbums;
use AdzerCMS\BuilderProjects\Repository\ProjectSavedBlockRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class SavedBlocksTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->record('79990000002');
        $this->client->loginUser($this->user);
    }

    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0008')]
    #[Group('ACMS-US-0078')]
    public function testSavedBlocksOfProjectGoToItsPagesOnly(): void
    {
        [$fiber, $other] = [$this->home('Fiber'), $this->home('Other')];
        $album = self::service(ProjectAlbums::class)->of($fiber->getProject());
        $picture = $album->store($this->picture('fiber.png'));
        $this->em->persist(new SavedBlock('Block of the site', 'text', ['title' => 'About us']));
        $this->em->flush();

        $builder = $this->editor($fiber);
        self::assertSame([], json_decode((string) $builder->attr('data-saved'), true), 'the blocks of the site stay on the site');
        $this->post((string) $builder->attr('data-keep'), ['name' => 'Hero', 'type' => 'hero', 'values' => json_encode(['title' => 'Fiber', 'picture' => $picture]), 'style' => '{}']);
        self::assertResponseIsSuccessful();
        $entry = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([$entry['id']], array_column(json_decode((string) $this->editor($fiber)->attr('data-saved'), true), 'id'), 'the project shows its saved block');
        touch((string) $album->path($picture), (int) strtotime('-2 days'));
        self::command('adzercms:builder-projects')->execute([]);
        self::assertNotNull($album->path($picture), 'a picture of a saved block of the project stays');

        self::assertSame([], json_decode((string) $this->editor($other)->attr('data-saved'), true), 'another project does not show the block');
        $this->post(str_replace('/projects/'.$fiber->getProject()->getId().'/pages/'.$fiber->getId().'/', '/projects/'.$other->getProject()->getId().'/pages/'.$other->getId().'/', $entry['drop']));
        self::assertResponseStatusCodeSame(404, 'a block is deleted from its project only');
    }

    #[Group('ACMS-BLD-0051')]
    #[Group('ACMS-BLD-0020')]
    #[Group('ACMS-US-0078')]
    public function testBlockOverTheSizeOfProjectIsNotSaved(): void
    {
        $text = str_repeat('a', ProjectLimits::SIZE * ProjectLimits::MEGABYTE);
        $this->post((string) $this->editor($this->home('Fiber'))->attr('data-keep'), ['name' => 'About', 'type' => 'text', 'values' => json_encode(['title' => 'About us', 'text' => $text]), 'style' => '{}']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => self::phrase(t('builder.refusal.size', ['megabytes' => ProjectLimits::SIZE]))], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame([], self::service(ProjectSavedBlockRepository::class)->findAll());
    }

    private function editor(ProjectPage $page): Crawler
    {
        return $this->client->request('GET', '/builder/projects/'.$page->getProject()->getId().'/pages/'.$page->getId().'/editor')->filter('[data-builder]');
    }

    private function home(string $name): ProjectPage
    {
        $project = new Project($this->user, $name);
        $home = new ProjectPage($project, $name, '/');
        $this->em->persist($project);
        $this->em->persist($home);
        $this->em->flush();

        return $home;
    }
}
