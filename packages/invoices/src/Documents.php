<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Core\Notice\Attachment;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\PdfDocuments;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\QrImage;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Entity\Requisites;
use AdzerCMS\Organizations\Facsimiles;
use NumberToWords\NumberToWords;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Documents
{
    public const INVOICE = '@Invoices/document/invoice.html.twig';
    public const ACT = '@Invoices/document/act.html.twig';
    public const STATEMENT = '@Invoices/document/statement.html.twig';
    public const PAGE = '@Invoices/document/_page.html.twig';

    private const SEPARATOR = '|';
    private const PURPOSE = 210;

    public function __construct(
        private QrImage $qr,
        private Facsimiles $facsimiles,
        private InvoiceSettings $settings,
        private TranslatorInterface $translator,
        private PdfDocuments $documents,
    ) {
    }

    /** @return array<string, mixed> */
    public function invoice(Invoice $invoice): array
    {
        return $this->parties($invoice) + ['qr' => $this->qr->dataUri($this->payment($invoice))];
    }

    /** @return array<string, mixed> */
    public function act(Invoice $invoice): array
    {
        return $this->parties($invoice);
    }

    /**
     * @param list<array{date: \DateTimeImmutable, name: TranslatableInterface, debit: string, credit: string}> $rows
     *
     * @return array<string, mixed>
     */
    public function statement(
        Organization $payer,
        Organization $seller,
        Period $period,
        array $rows,
        string $opening,
    ): array {
        $debit = array_reduce($rows, static fn (string $sum, array $row): string => Money::add($sum, $row['debit']), '0.00');
        $credit = array_reduce($rows, static fn (string $sum, array $row): string => Money::add($sum, $row['credit']), '0.00');

        return $this->issuer($seller->getRequisites(), $seller) + [
            'payer' => $payer->getRequisites(),
            'payerSeal' => !$payer->isWithoutSeal(),
            'seller' => $seller->getRequisites(),
            'period' => $period,
            'until' => $period->until()->modify('-1 day'),
            'rows' => $rows,
            'opening' => $opening,
            'debit' => $debit,
            'credit' => $credit,
            'closing' => Money::add(Money::sub($opening, $credit), $debit),
        ];
    }

    /** @param array<string, mixed> $context */
    public function pdf(string $template, array $context): string
    {
        return $this->documents->file(self::PAGE, $context + ['document' => $template]);
    }

    public function attachment(Invoice $invoice, bool $act): Attachment
    {
        return new Attachment(
            $this->fileName($act ? self::ACT : self::INVOICE, $act ? (string) $invoice->getActNumber() : $invoice->getNumber()),
            PdfDocuments::MIME,
            $this->pdf($act ? self::ACT : self::INVOICE, $act ? $this->act($invoice) : $this->invoice($invoice)),
        );
    }

    public function fileName(string $template, string|TranslatableInterface $number): string
    {
        $kind = [self::INVOICE => 'invoice', self::ACT => 'act', self::STATEMENT => 'statement'][$template];
        $number = str_replace(['/', ' '], '-', $number instanceof TranslatableInterface ? $number->trans($this->translator) : $number);

        return sprintf('%s %s.pdf', $this->translator->trans('invoices.file.'.$kind), $number);
    }

    public function payment(Invoice $invoice): string
    {
        $seller = $invoice->getSellerRequisites();
        $purpose = $this->translator->trans('invoices.document.payment', ['number' => $invoice->getNumber(), 'purpose' => $invoice->getPurpose()]);

        return implode(self::SEPARATOR, array_map(static fn (string $field): string => str_replace(self::SEPARATOR, ' ', $field), [
            'ST00012',
            'Name='.$seller->getName(),
            'PersonalAcc='.$seller->getBankAccount(),
            'BankName='.$seller->getBankName(),
            'BIC='.$seller->getBankBik(),
            'CorrespAcc='.$seller->getBankCorrespondent(),
            'PayeeINN='.$seller->getInn(),
            'KPP='.$seller->getKpp(),
            'Sum='.Money::toMinorUnits($invoice->getAmount()),
            'Purpose='.mb_substr($purpose, 0, self::PURPOSE),
        ]));
    }

    public static function signer(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $surname = array_shift($parts);

        if (null === $surname) {
            return '';
        }

        return trim($surname.' '.implode(' ', array_map(
            static fn (string $part): string => mb_substr($part, 0, 1).'.',
            $parts,
        )));
    }

    public function words(string $amount): string
    {
        $minor = Money::toMinorUnits($amount);
        $locale = $this->translator->getLocale();
        $words = (new NumberToWords())->getCurrencyTransformer(substr($locale, 0, 2))->toWords($minor - $minor % 100, Money::CURRENCY);

        return $this->translator->trans('invoices.document.words', [
            'words' => mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1),
            'kopecks' => $minor % 100,
            'padded' => sprintf('%02d', $minor % 100),
        ]);
    }

    /** @return array<string, mixed> */
    private function parties(Invoice $invoice): array
    {
        return $this->issuer($invoice->getSellerRequisites(), $invoice->getSeller()) + [
            'invoice' => $invoice,
            'items' => array_map(static fn (array $item): array => $item + ['sum' => Money::multiply($item['price'], $item['quantity'])], $invoice->getItems()),
            'payer' => $invoice->getPayerRequisites(),
            'payerSeal' => !$invoice->getPayer()?->isWithoutSeal(),
            'seller' => $invoice->getSellerRequisites(),
            'vat' => $this->vatLine($invoice),
            'words' => $this->words($invoice->getAmount()),
        ];
    }

    /** @return array<string, mixed> */
    private function issuer(Requisites $seller, ?Organization $organization): array
    {
        return [
            'basis' => $this->settings->basis(),
            'signature' => null === $organization ? null : $this->facsimiles->dataUri($organization, Facsimiles::SIGNATURE),
            'stamp' => null === $organization ? null : $this->facsimiles->dataUri($organization, Facsimiles::STAMP),
            'director' => $seller->getDirector(),
            'directorPost' => $seller->getDirectorPost(),
            'accountant' => $seller->getAccountant(),
        ];
    }

    private function vatLine(Invoice $invoice): string
    {
        return 0 === $invoice->getVatPercent()
            ? $this->translator->trans('invoices.document.no_vat')
            : $this->translator->trans('invoices.document.vat', [
                'percent' => $invoice->getVatPercent(),
                'amount' => number_format((float) $invoice->getVat(), Money::SCALE, ',', ' '),
            ]);
    }
}
