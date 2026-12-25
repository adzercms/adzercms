<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\LedgerKinds;
use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Opotopo\Catalog as OpotopoCatalog;
use AdzerCMS\Opotopo\OpotopoBundle;
use AdzerCMS\Pages\Block;
use AdzerCMS\Posts\PostsBundle;
use AdzerCMS\Realtime\LiveEntities;
use AdzerCMS\Shop\Listing\CategoryCommodity;
use AdzerCMS\Shop\Listing\ListingChanges;
use AdzerCMS\Shop\Listing\OrderOnOpotopo;
use AdzerCMS\Shop\Listing\ProductCommodity;
use AdzerCMS\Shop\Listing\ShopListings;
use AdzerCMS\Shop\Listing\ShopOrders;
use AdzerCMS\Shop\Post\PostSection;
use AdzerCMS\Shop\Post\ProductPosts;
use AdzerCMS\Shop\Site\ProductsBlock;
use AdzerCMS\Shop\Support\OrderTickets;
use AdzerCMS\Support\SupportBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class ShopBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Shop\\', '../src/')
            ->exclude(['../src/Entity/', '../src/Site/', '../src/ShopBundle.php', '../src/LiveOrders.php', '../src/OrderEntry.php', '../src/OrderEntries.php', '../src/Listing/ShopListings.php', '../src/Listing/ListingChanges.php', '../src/Listing/ShopOrders.php', '../src/Listing/OrderOnOpotopo.php', '../src/Listing/ProductCommodity.php', '../src/Listing/CategoryCommodity.php', '../src/Post/', '../src/Support/']);

        if (interface_exists(Block::class)) {
            $container->services()->set(ProductsBlock::class)->autowire()->autoconfigure();
        }

        if (interface_exists(LedgerKinds::class)) {
            $container->services()->set(OrderEntries::class)->autowire()->autoconfigure();
        }

        if (interface_exists(LiveEntities::class)) {
            $container->services()->set(LiveOrders::class)->autowire()->autoconfigure();
        }

        if (interface_exists(OpotopoCatalog::class)) {
            $container->services()->set(ShopListings::class)->autowire()->autoconfigure();
            $container->services()->set(ShopOrders::class)->autowire()->autoconfigure();
        }

        /** @var array<string, class-string> $bundles */
        $bundles = $builder->getParameter('kernel.bundles');
        if (\in_array(OpotopoBundle::class, $bundles, true)) {
            $container->services()->set(ListingChanges::class)->autowire()->autoconfigure();
            $container->services()->set(OrderOnOpotopo::class)->autowire()->autoconfigure();
            $container->services()->set(ProductCommodity::class)->autoconfigure();
            $container->services()->set(CategoryCommodity::class)->autoconfigure();
        }
        if (\in_array(PostsBundle::class, $bundles, true)) {
            $container->services()->set(ProductPosts::class)->autowire()->autoconfigure();
            $container->services()->set(PostSection::class)->autowire()->autoconfigure();
        }
        if (\in_array(SupportBundle::class, $bundles, true)) {
            $container->services()->set(OrderTickets::class)->autowire()->autoconfigure();
        }
    }
}
