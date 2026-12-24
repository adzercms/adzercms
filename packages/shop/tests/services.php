<?php

declare(strict_types=1);

use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Posts\PostsBundle;
use AdzerCMS\Posts\Tests\Fixture\Board;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Catalog\DefaultOrder;
use AdzerCMS\Shop\Form\TextComposer;
use AdzerCMS\Shop\Photo\PhotoDisplay;
use AdzerCMS\Shop\Place\Marks;
use AdzerCMS\Shop\Place\ProductActions;
use AdzerCMS\Shop\Sale\OrderDiscount;
use AdzerCMS\Shop\Sale\SaleRule;
use AdzerCMS\Shop\Tests\Fixture\Buttons;
use AdzerCMS\Shop\Tests\Fixture\Clerk;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Fixture\Coupon;
use AdzerCMS\Shop\Tests\Fixture\Ledger;
use AdzerCMS\Shop\Tests\Fixture\Passports;
use AdzerCMS\Shop\Tests\Fixture\PriceLimit;
use AdzerCMS\Shop\Tests\Fixture\Ration;
use AdzerCMS\Shop\Tests\Fixture\Shelves;
use AdzerCMS\Shop\Tests\Fixture\Stamp;
use AdzerCMS\Shop\Tests\Fixture\Voucher;
use AdzerCMS\Shop\Tests\Fixture\Weights;
use AdzerCMS\Shop\Tests\Fixture\WeightsTab;
use AdzerCMS\Shop\Tests\Stand\Bulk;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use AdzerCMS\Shop\Tests\Stand\Markdown;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    $bundles = $builder->getParameter('kernel.bundles');
    if (\is_array($bundles) && \in_array(PostsBundle::class, $bundles, true)) {
        $container->services()->set(Board::class)->autoconfigure()->public();
    }
    $container->services()->set(Counters::class)->autoconfigure()->public();
    $container->services()->set(Ledger::class)->autowire()->autoconfigure()->public();
    $container->services()->set(Passports::class)->autoconfigure()->public();
    $container->services()->set(Shelves::class)->autoconfigure()->public();
    $container->services()->set(Till::class)->autoconfigure()->public();
    $container->services()->set(Voucher::class)->autowire()->autoconfigure()->public();
    $container->services()->set(Weights::class)->autoconfigure()->public();
    $container->services()->set(WeightsTab::class)->autowire()->autoconfigure();
    $container->services()->set(Marks::class)->autowire()->public();
    $container->services()->set(Buttons::JUNIOR, Buttons::class)->args([Buttons::JUNIOR])->tag(ProductActions::class)->public();
    $container->services()->set(Buttons::SENIOR, Buttons::class)->args([Buttons::SENIOR])->tag(ProductActions::class, ['priority' => 1])->public();
    $container->services()->set(Bulk::FIRST, Bulk::class)->autoconfigure()->public();
    $container->services()->set(Bulk::SECOND, Bulk::class)->autoconfigure()->public();
    $container->services()->set(Clerk::JUNIOR, Clerk::class)->args([Clerk::JUNIOR])->tag(TextComposer::class);
    $container->services()->set(Clerk::SENIOR, Clerk::class)->args([Clerk::SENIOR])->tag(TextComposer::class, ['priority' => 1]);
    $container->services()->set(Coupon::JUNIOR, Coupon::class)->tag(OrderDiscount::class)->public();
    $container->services()->set(Coupon::SENIOR, Coupon::class)->tag(OrderDiscount::class, ['priority' => 1])->public();
    $container->services()->set(Markdown::FIRST, Markdown::class)->autoconfigure()->public();
    $container->services()->set(Markdown::SECOND, Markdown::class)->autoconfigure()->public();
    $container->services()->set(Dollars::class)->autoconfigure()->public();
    $container->services()->set(PriceLimit::SECOND, PriceLimit::class)->autowire()->args([PriceLimit::SECOND])->tag(CatalogFilter::class)->tag(DefaultOrder::class)->public();
    $container->services()->set(PriceLimit::FIRST, PriceLimit::class)->autowire()->args([PriceLimit::FIRST])->tag(CatalogFilter::class, ['priority' => 1])->tag(DefaultOrder::class, ['priority' => 1])->public();
    $container->services()->set(Ration::JUNIOR, Ration::class)->tag(SaleRule::class)->public();
    $container->services()->set(Ration::SENIOR, Ration::class)->tag(SaleRule::class, ['priority' => 1])->public();
    $container->services()->set(Stamp::JUNIOR, Stamp::class)->tag(PhotoDisplay::class)->public();
    $container->services()->set(Stamp::SENIOR, Stamp::class)->tag(PhotoDisplay::class, ['priority' => 1])->public();
};
