<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Tests;

use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Opotopo\Tests\Marketplace;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;

final class ListingsTest extends CatalogTestCase
{
    use Marketplace;

    private const EXTENSIONS = '00000000-0000-0000-0032-00000000000b';
    private const AUTHOR_LISTING = '0199a000-0000-7000-8000-0000000000aa';

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-EXT-0006')]
    #[Group('ACMS-EXT-0020')]
    #[Group('ACMS-EXT-0027')]
    public function testPublishedOperatorEntriesGoToOpotopoAsRepositoryListingsWithLicensePrice(): void
    {
        $this->connect();
        $this->pictured($this->entry('acme/shop', price: '1500.00', package: self::package('Online store', title: ['en' => 'Shop'])), 'front.png');
        $this->entry('acme/blog', package: self::package('Blog posts'));
        $this->entry('acme/draft');
        $this->entry('acme/branch', package: self::package('Module without a release', version: '1.0.x-dev'));
        $author = $this->author('+79990000001');
        $this->entry('acme/theirs', package: self::package('Their module', author: $author->getKey()), author: $author)->decide(Decision::Published);
        $this->em->flush();

        $job = self::command('adzercms:opotopo');

        self::assertSame(Command::SUCCESS, $job->execute(['--catalog' => 'extensions']), $job->getDisplay());
        $items = self::items($this->synced[0]['body']);
        self::assertSame([[$this->uploads[0]['request']['fileId'] ?? null], 'image/webp'], [\is_array($items[0]) ? $items[0]['imageFileIds'] ?? null : null, $this->uploads[0]['type']]);
        self::assertSame([
            self::listing('acme/shop', 'Shop', 'Online store', 1500),
            self::listing('acme/blog', 'acme/blog', 'Blog posts', 0),
        ], array_map(static fn (mixed $item): mixed => \is_array($item) ? array_diff_key($item, ['imageFileIds' => true]) : $item, $items));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-EXT-0024')]
    #[Group('ACMS-EXT-0026')]
    public function testPublishedEntriesArePlacedIntoTheCollectionAndWithdrawnOnesAreRemoved(): void
    {
        $this->connect();
        $shop = $this->entry('acme/shop', package: self::package('Online store'));
        $this->entry('acme/draft');
        $author = $this->author('+79990000001');
        $theirs = self::package('Their module', author: $author->getKey());
        $this->entry('acme/theirs', package: $theirs, author: $author)->know($theirs, self::AUTHOR_LISTING)->decide(Decision::Published);
        $this->entry('acme/unlisted', package: self::package('Unlisted module', author: $author->getKey()), author: $author)->decide(Decision::Published);
        $this->em->flush();

        $job = self::command('adzercms:opotopo');

        self::assertSame(Command::SUCCESS, $job->execute(['--catalog' => 'extensions']), $job->getDisplay());
        $shop->decide(Decision::Withdrawn);
        $this->em->flush();
        self::assertSame(Command::SUCCESS, $job->execute(['--catalog' => 'extensions']), $job->getDisplay());

        self::assertSame([
            ['key' => self::KEY, 'collectionId' => Opotopo::COLLECTION_ID, 'advertisementIds' => [$this->ads['acme/shop'], self::AUTHOR_LISTING]],
            ['key' => self::KEY, 'collectionId' => null, 'advertisementIds' => [$this->ads['acme/shop']]],
        ], $this->moved);
    }

    /** @return array<string, mixed> */
    private static function listing(string $name, string $title, string $description, int $price): array
    {
        return [
            'sku' => $name,
            'title' => $title,
            'description' => $description,
            'offerType' => 'PRODUCT',
            'categoryId' => self::EXTENSIONS,
            'repositoryPackage' => ['manager' => 'COMPOSER', 'name' => $name],
            'packageGitSource' => ['repositoryUrl' => self::SOURCE],
            'variants' => [['name' => self::phrase('extensions.license'), 'price' => $price, 'includes3dModel' => false]],
        ];
    }
}
