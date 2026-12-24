<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Tests;

use AdzerCMS\Builder\Controller\UploadController;
use AdzerCMS\Builder\ProjectFile;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Pages\Entity\MenuEntry;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Repository\MenuEntryRepository;
use AdzerCMS\Pages\Repository\PageRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ZoneTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use SplitHosts;

    private const LIST = '/admin/pages';

    #[Group('ACMS-BLD-0027')]
    #[Group('ACMS-US-0107')]
    public function testCanvasShowsPageInItsZone(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);
        $this->admin();
        $page = new Page('Tariffs', '/tariffs', 'en');
        $page->edit('Tariffs', '/tariffs', null, true, null);
        $this->em->persist($page);
        $this->em->persist(MenuEntry::ofPage($page));
        $this->em->flush();

        $frame = $this->client->request('GET', self::LIST.'/'.$page->getId().'/builder/frame');

        self::assertSame(['en', self::ZONE.'/tariffs'], [$frame->filter('html')->attr('lang'), $frame->filter('.site-nav a')->attr('href')]);
    }

    #[Group('ACMS-BLD-0019')]
    #[Group('ACMS-PAGE-0065')]
    #[Group('ACMS-US-0107')]
    public function testProjectUploadedFromTabOfZoneGoesToItsPages(): void
    {
        $this->admin();
        $this->em->persist(new Page('Тарифы', '/tariffs'));
        $this->em->flush();
        $upload = (string) $this->arrive(self::LIST.'?zone=en')->filter('button[hx-get*="upload"]')->attr('hx-get');

        $this->post($upload, [], [UploadController::FILE => $this->archive()]);

        self::assertResponseRedirects(self::LIST.'?zone=en');
        self::assertSame(['Tariffs'], array_map(static fn (Page $page): string => $page->getTitle(), self::service(PageRepository::class)->ordered('en')));
        self::assertCount(1, array_filter(self::service(MenuEntryRepository::class)->ordered('en'), static fn (MenuEntry $entry): bool => null !== $entry->getPage()));
        self::assertSame([], self::service(MenuEntryRepository::class)->ordered(null));
    }

    private function archive(): UploadedFile
    {
        $file = $this->scratchFile('project.zip', '');
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file->getPathname(), \ZipArchive::OVERWRITE));
        $zip->addFromString(ProjectFile::DOCUMENT, json_encode(['format' => ProjectFile::FORMAT, 'pages' => [['path' => '/tariffs', 'title' => 'Tariffs', 'blocks' => []]]], \JSON_THROW_ON_ERROR));
        $zip->close();

        return new UploadedFile($file->getPathname(), 'project.zip', null, null, true);
    }
}
