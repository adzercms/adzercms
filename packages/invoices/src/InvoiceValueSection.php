<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Text\ValueSection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class InvoiceValueSection implements ValueSection
{
    public function __construct(
        private Invoices $invoices,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function values(): array
    {
        return $this->invoices->ready() ? ['list' => $this->urls->generate('cabinet_invoices', [], UrlGeneratorInterface::ABSOLUTE_URL)] : [];
    }
}
