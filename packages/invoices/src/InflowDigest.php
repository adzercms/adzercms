<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Invoices\Controller\Admin\BankController;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\Repository\InflowRepository;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\DigestSection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class InflowDigest implements DigestSection
{
    public function __construct(
        private InflowRepository $inflows,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function lines(): array
    {
        return array_map(fn (Inflow $inflow): DigestLine => new DigestLine($this->translator->trans('invoices.digest.line', [
            'day' => $inflow->getDay(),
            'amount' => Money::precise($inflow->getAmount()),
            'payer' => $inflow->getPayerName() ?? $inflow->getPayerInn() ?? '-',
            'purpose' => $inflow->getPurpose(),
        ]), $this->urls->generate(BankController::ROUTE, [Table::RECORD => $inflow->getId()], UrlGeneratorInterface::ABSOLUTE_URL)), $this->inflows->waiting());
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('invoices.digest.summary', ['count' => $count]);
    }
}
