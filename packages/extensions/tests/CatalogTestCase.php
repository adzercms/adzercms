<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Tests;

use AdzerCMS\Contracts\Module\Category;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Core\Composer\Localized;
use AdzerCMS\Core\Composer\Package;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Photo\SentPhotos;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Extensions\Entity\Extension;
use AdzerCMS\Extensions\Entity\ExtensionAuthor;
use AdzerCMS\Extensions\ExtensionImages;
use AdzerCMS\Extensions\Repository\ExtensionRepository;

abstract class CatalogTestCase extends SchemaTestCase
{
    use Accounts;
    use Browser;

    protected const SOURCE = 'https://github.com/acme/code';

    protected function operate(): void
    {
        $this->admin();
    }

    protected function author(string $phone, ?string $email = null): ExtensionAuthor
    {
        $author = new ExtensionAuthor($this->record($phone, $email));
        $this->em->persist($author);
        $this->em->flush();

        return $author;
    }

    protected function entry(string $name, ExtensionType $type = ExtensionType::Module, ?string $price = null, ?Package $package = null, ?string $demo = null, ?ExtensionAuthor $author = null): Extension
    {
        $entry = (new Extension($author))->describe($name, $type, $price, $demo)->know($package);
        $entry->place(\count(self::extensions()->findAll()) + 1);
        $this->em->persist($entry);
        $this->em->flush();

        return $entry;
    }

    protected function pictured(Extension $entry, string ...$files): Extension
    {
        self::service(ExtensionImages::class)->attach($entry, new SentPhotos($entry->getImages(), array_values(array_map($this->picture(...), $files))));
        $this->em->flush();

        return $entry;
    }

    /**
     * @param list<Category>        $categories
     * @param array<string, string> $translations
     * @param array<string, string> $title
     */
    protected static function package(string $description, ?string $homepage = null, array $categories = [Category::Other], array $translations = [], ?string $author = null, array $title = [], string $version = '1.0.0'): Package
    {
        return new Package(Localized::title(['extra' => ['adzercms' => ['title' => $title]]]), new Localized($description, $translations), $version, $categories, self::SOURCE, $homepage, Registry::TYPE, null, null, $author);
    }

    protected static function extensions(): ExtensionRepository
    {
        return self::service(ExtensionRepository::class);
    }
}
