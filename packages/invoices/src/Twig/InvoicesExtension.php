<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Twig;

use AdzerCMS\Invoices\Documents;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class InvoicesExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('signer', Documents::signer(...))];
    }
}
