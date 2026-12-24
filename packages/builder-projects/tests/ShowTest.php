<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Tests;

use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectPage;
use AdzerCMS\BuilderProjects\ProjectAccess;
use AdzerCMS\BuilderProjects\Repository\ProjectBlockRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ShowTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Templates;

    private User $author;
    private Project $project;
    private ProjectPage $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = $this->record('79990000002', 'author@example.org');
        $this->home = $this->site($this->author, ProjectAccess::Link);
        $this->project = $this->home->getProject();
        $this->client->disableReboot();
    }

    #[Group('ACMS-BLD-0014')]
    #[Group('ACMS-BLD-0013')]
    #[Group('ACMS-US-0079')]
    #[Group('ACMS-US-0078')]
    public function testVisitorSeesApprovedVersionByLinkAsSiteWithItsMenu(): void
    {
        $this->version($this->project, Decision::Published);
        $show = '/templates/'.$this->project->getToken();

        $page = $this->client->request('GET', $show);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow', 'search engines do not index the show');
        self::assertSame('Fiber', trim($page->filter('.site-main h1')->text()));
        self::assertSame([['Fiber', $show, 'page'], ['About', $show.'/about', null]], $page->filter('.site-nav a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href'), $link->attr('aria-current')]), 'the menu is the pages of the version');
        $this->client->request('GET', (string) $page->filter('.site-main img')->attr('src'));
        self::assertResponseHeaderSame('Content-Type', 'image/webp', 'the pictures of the show go to a visitor');

        $about = $this->client->request('GET', $show.'/about')->filter('.site-main');
        self::assertStringContainsString('Fiber since 2020', $about->text());
        self::assertSame('A week free', $about->filter('dialog.site-window #promo .site-heading')->text(), 'a window of the page stays a window');
        $this->client->request('GET', $show.'/team');
        self::assertResponseStatusCodeSame(404);

        [$hero] = self::service(ProjectBlockRepository::class)->of($this->home);
        $hero->fill(['title' => 'Fiber shop'] + $hero->getValues());
        $this->em->flush();
        $this->version($this->project, Decision::Pending);
        self::assertSame('Fiber', trim($this->client->request('GET', $show)->filter('.site-main h1')->text()), 'editing the project and a new version leave the approved one in the show');

        $this->client->loginUser($this->author);
        self::assertSame($show, $this->client->request('GET', '/builder/projects/'.$this->project->getId())->filter('[data-show]')->attr('href'), 'the owner opens the show from the project');
    }

    #[Group('ACMS-BLD-0014')]
    #[Group('ACMS-US-0079')]
    public function testShowOfProjectWithoutHomePageOpensItsFirstPage(): void
    {
        $this->em->clear();
        $this->em->remove($this->reread($this->home));
        $this->em->flush();
        $this->version($this->project, Decision::Published);

        self::assertStringContainsString('Fiber since 2020', $this->client->request('GET', '/templates/'.$this->project->getToken())->filter('.site-main')->text());
    }

    #[Group('ACMS-BLD-0014')]
    #[Group('ACMS-BLD-0013')]
    #[Group('ACMS-BLD-0012')]
    #[Group('ACMS-US-0078')]
    #[DataProvider('hidden')]
    public function testShowGoesOnlyWithApprovedVersionOfProjectBeyondOwner(Decision $last, ProjectAccess $access): void
    {
        $this->version($this->project, Decision::Published);
        $version = $this->version($this->project, $last);
        $this->project->setAccess($access);
        $this->em->flush();

        $this->client->request('GET', '/templates/'.$this->project->getToken());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/builder/versions/'.$version->getId().'/pictures/'.$version->getCover());
        self::assertResponseStatusCodeSame(404, 'the pictures of a version out of the show stay with the owner');
    }

    /** @return iterable<string, array{Decision, ProjectAccess}> */
    public static function hidden(): iterable
    {
        yield 'the operator withdrew the latest approved version' => [Decision::Withdrawn, ProjectAccess::Open];
        yield 'the project went back to its owner alone' => [Decision::Published, ProjectAccess::Personal];
    }
}
