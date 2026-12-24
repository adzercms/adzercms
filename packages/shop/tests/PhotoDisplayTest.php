<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Attachment\StaleFiles;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Form\ProductEditor;
use AdzerCMS\Shop\Tests\Fixture\Stamp;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

final class PhotoDisplayTest extends ShopTestCase
{
    #[Group('ACMS-SHOP-0129')]
    public function testFileOfSeniorModuleIsShownInPlaceOfPhoto(): void
    {
        $product = $this->product($this->category('Кружки'), 'Кружка', '300');
        $file = self::service(Photos::class)->store($this->picture('front.png'), Photo::PLACE, Photo::SIDE);
        $product->show($file);
        $this->em->flush();
        $original = '/shop/photo/'.$file;

        $this->assertLeads($original.'?v=former', $original);

        $senior = self::service(Stamp::class, Stamp::SENIOR);
        $senior->version = 'senior';
        self::service(Stamp::class, Stamp::JUNIOR)->version = 'junior';
        $shown = $original.'?v=senior';

        self::assertSame([$shown], $this->arrive('/shop')->filter('.offer-cover')->extract(['src']));
        $page = $this->arrive('/shop/'.$product->getId());
        self::assertSame([$shown], $page->filter('.photos img')->extract(['src']));
        self::assertSame(
            [Request::create($shown)->getUri()],
            json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR)['@graph'][0]['image'],
        );

        $this->assertLeads($original, $shown);
        $this->assertLeads($original.'?v=junior', $shown);
        $this->client->request('GET', $shown);
        self::assertResponseHeaderSame('Cache-Control', 'immutable, max-age=31536000, public');
        self::assertSame('senior', $this->client->getInternalResponse()->getContent());

        $senior->version = null;
        $this->assertLeads($shown, $original.'?v=junior');
    }

    #[Group('ACMS-CORE-1287')]
    #[Group('ACMS-SHOP-0174')]
    #[Group('ACMS-SHOP-0175')]
    public function testPhotoComesInTheWidthsOfItsPlacesAndTakesThemAway(): void
    {
        $canvas = new \Imagick();
        $canvas->newImage(1200, 600, 'gray');
        $canvas->setImageFormat('png');
        $product = $this->product($this->category('Кружки'), 'Кружка', '300');
        $file = self::service(Photos::class)->store($this->scratchFile('wide.png', $canvas->getImageBlob()), Photo::PLACE, Photo::SIDE);
        $product->show($file);
        $this->em->flush();
        $whole = '/shop/photo/'.$file;

        $photo = $this->arrive('/shop/'.$product->getId())->filter('.photos img');
        self::assertSame($whole, $photo->attr('src'));
        self::assertSame(implode(', ', [$whole.'?w=160 160w', $whole.'?w=320 320w', $whole.'?w=640 640w', $whole.'?w=960 960w', $whole.' 1600w']), $photo->attr('srcset'));

        $this->client->request('GET', $whole.'?w=320');
        self::assertResponseHeaderSame('Cache-Control', 'immutable, max-age=31536000, public');
        $sized = new \Imagick();
        $sized->readImageBlob($this->client->getInternalResponse()->getContent());
        self::assertSame(['WEBP', 320, 160], [$sized->getImageFormat(), $sized->getImageWidth(), $sized->getImageHeight()]);
        self::assertCount(1, self::sized());
        $this->assertLeads($whole.'?w=321', $whole);

        $editor = self::service(ProductEditor::class);
        $shown = $this->reread($product);
        $editor->remove($shown);
        self::assertNull($editor->purge($shown));
        self::service(StaleFiles::class)->release();
        self::assertSame([], self::sized());
    }

    /** @return list<string> */
    private static function sized(): array
    {
        return glob(self::parameter('adzercms.files_dir').'/shop-sized/*/*/*') ?: [];
    }

    private function assertLeads(string $address, string $target): void
    {
        $this->client->request('GET', $address);
        self::assertResponseRedirects($target, 302);
        self::assertFalse($this->client->getResponse()->headers->hasCacheControlDirective('public'));
    }
}
