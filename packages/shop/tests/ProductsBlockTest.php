<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ProductsBlockTest extends ShopTestCase
{
    #[Group('ACMS-SHOP-0034')]
    #[Group('ACMS-US-0042')]
    public function testSitePageShowsProductsOfChosenCategoriesInTheirOrderAndAddsToCartInPlace(): void
    {
        [$mugs, $cups, $plates] = [$this->category('Кружки', 1), $this->category('Чашки', 2), $this->category('Блюдца', 3)];
        $mug = $this->product($mugs, 'Кружка', '300');
        $this->product($this->category('Походные', 1, $mugs), 'Термокружка', '900');
        $this->product($cups, 'Чашка', '200');
        $this->product($plates, 'Блюдце', '100');
        $page = new Page('Главная', Page::ROOT);
        $page->edit('Главная', Page::ROOT, null, true, null);
        $this->em->persist($page);
        $chosen = array_map(static fn (?int $id): array => ['category' => (string) $id], [$plates->getId(), $mugs->getId()]);
        $block = new PageBlock($page, 'products', ['title' => 'Популярное', 'categories' => json_encode($chosen, \JSON_THROW_ON_ERROR)]);
        $block->place(0);
        $this->em->persist($block);
        $this->em->flush();

        $home = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame(['Популярное', 'Блюдца', 'Кружки', 'Походные'], self::texts($home, '.site-heading'));
        self::assertSame(['Блюдце', 'Кружка', 'Термокружка'], self::texts($home, '.offer-title'));

        $this->client->submit($home->filter('#product-'.$mug->getId().' form')->form());
        self::assertResponseRedirects('/#product-'.$mug->getId());

        $this->em->clear();
        ($this->em->find(PageBlock::class, $block->getId()) ?? self::fail('the block is gone'))->fill(['title' => 'Все товары']);
        $this->em->flush();
        self::assertSame(['Кружка', 'Термокружка', 'Чашка', 'Блюдце'], self::texts($this->client->request('GET', '/'), '.offer-title'), 'a block without categories shows all of them');
    }

    /** @return list<string> */
    private static function texts(Crawler $page, string $selector): array
    {
        return $page->filter($selector)->each(static fn (Crawler $element): string => $element->text());
    }
}
