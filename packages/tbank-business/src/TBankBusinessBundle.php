<?php

declare(strict_types=1);

namespace AdzerCMS\TBankBusiness;

use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use AdzerCMS\Invoices\BankKind;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class TBankBusinessBundle extends Module
{
    public static function kind(): Kind
    {
        return BankKind::Bank;
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('AdzerCMS\\TBankBusiness\\', '../src/')
            ->exclude(['../src/TBankBusinessBundle.php']);
    }
}
