<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Leads\Site\LeadBlock;
use AdzerCMS\Pages\Block;
use AdzerCMS\Realtime\LiveEntities;
use AdzerCMS\Support\DigestSection;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class LeadsBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Feature;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\Leads\\', '../src/')
            ->exclude(['../src/Entity/', '../src/Site/', '../src/LeadsBundle.php', '../src/OverdueDigest.php', '../src/LiveLeads.php']);

        if (interface_exists(Block::class)) {
            $container->services()->set(LeadBlock::class)->autowire()->autoconfigure();
        }
        if (interface_exists(DigestSection::class)) {
            $container->services()->set(OverdueDigest::class)->autowire()->autoconfigure();
        }
        if (interface_exists(LiveEntities::class)) {
            $container->services()->set(LiveLeads::class)->autowire()->autoconfigure();
        }
    }
}
