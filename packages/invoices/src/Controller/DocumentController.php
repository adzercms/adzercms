<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Controller;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\PdfDocuments;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Invoices\Documents;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\Invoices;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

#[Route('/invoices')]
#[IsGranted(Role::USER)]
final class DocumentController extends AbstractController
{
    public function __construct(
        private readonly Documents $documents,
        private readonly Invoices $invoices,
        private readonly InvoiceRepository $records,
        private readonly OrganizationRepository $organizations,
        private readonly Entries $entries,
    ) {
    }

    #[Route('/statement', name: 'invoice_statement', methods: ['GET'])]
    public function statement(Request $request): Response
    {
        $now = now();
        $period = Period::of($request, $now);
        $payer = $this->payer($request);
        $owner = $payer->getUser();
        $own = $owner === $this->getUser();
        $chosen = ['organization' => $payer->getId()];
        $choices = [];
        foreach ($own && null !== $owner ? [...$this->invoices->payers($owner), $payer] : [] as $organization) {
            $choices[(int) $organization->getId()] = $organization->getRequisites()->getName();
        }
        $several = \count($choices) > 1;

        return $this->preview(Documents::STATEMENT, $this->sheet($payer, $request) + [
            'title' => t('invoices.file.statement'),
            'file' => 'invoice_statement_file',
            'params' => $chosen + $request->query->all(),
            'own' => $own,
            'back' => match (true) {
                $own => null,
                null === $owner => $this->listing(),
                default => $this->entries->url(AdminEntry::User, ['id' => $owner->getId()]) ?? $this->listing(),
            },
            'kept' => $several ? [] : $chosen,
            'periods' => [
                ...$several ? [Filter::choice('organization', $choices, (string) $payer->getId())] : [],
                ...$period->filters((int) $now->format('Y') - 1, $now),
            ],
        ]);
    }

    #[Route('/statement/file', name: 'invoice_statement_file', methods: ['GET'])]
    public function statementFile(Request $request): Response
    {
        return $this->download(
            $this->documents->pdf(Documents::STATEMENT, $this->sheet($this->payer($request), $request)),
            Documents::STATEMENT,
            Period::of($request, now())->label(),
        );
    }

    #[Route('/{id}', name: 'invoice_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function invoice(Invoice $invoice): Response
    {
        $this->own($invoice);

        return $this->preview(Documents::INVOICE, $this->documents->invoice($invoice) + [
            'title' => t('invoices.invoice_number', ['number' => $invoice->getNumber()]),
            'file' => 'invoice_file',
            'params' => ['id' => $invoice->getId()],
            'back' => $this->listing(),
        ]);
    }

    #[Route('/{id}/file', name: 'invoice_file', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function invoiceFile(Invoice $invoice): Response
    {
        $this->own($invoice);

        return $this->download(
            $this->documents->pdf(Documents::INVOICE, $this->documents->invoice($invoice)),
            Documents::INVOICE,
            $invoice->getNumber(),
        );
    }

    #[Route('/{id}/act', name: 'invoice_act', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function act(Invoice $invoice): Response
    {
        $this->settled($invoice);

        return $this->preview(Documents::ACT, $this->documents->act($invoice) + [
            'title' => t('invoices.act_number', ['number' => $invoice->getActNumber()]),
            'file' => 'invoice_act_file',
            'params' => ['id' => $invoice->getId()],
            'back' => $this->listing(),
        ]);
    }

    #[Route('/{id}/act/file', name: 'invoice_act_file', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function actFile(Invoice $invoice): Response
    {
        $this->settled($invoice);

        return $this->download(
            $this->documents->pdf(Documents::ACT, $this->documents->act($invoice)),
            Documents::ACT,
            (string) $invoice->getActNumber(),
        );
    }

    // ACMS-INV-0062
    private function payer(Request $request): Organization
    {
        $id = $request->query->getInt('organization');
        $user = $this->getUser();
        $payer = match (true) {
            0 !== $id => $this->organizations->find($id),
            $user instanceof User => $this->invoices->payers($user)[0] ?? null,
            default => null,
        };

        if (null === $payer) {
            throw $this->createNotFoundException();
        }

        $this->owned($payer->getUser());

        return $payer;
    }

    /** @return array<string, mixed> */
    private function sheet(Organization $payer, Request $request): array
    {
        $sellers = $this->invoices->sellers();

        if ([] === $sellers) {
            throw $this->createNotFoundException();
        }

        $period = Period::of($request, now());

        return $this->documents->statement(
            $payer,
            $sellers[0],
            $period,
            $this->records->statement($payer, $period->since(), $period->until()),
            $this->records->opening($payer, $period->since()),
        );
    }

    private function own(Invoice $invoice): void
    {
        $this->owned($invoice->getUser());
    }

    private function listing(): string
    {
        $user = $this->getUser();

        return $this->generateUrl($user instanceof User && Role::Admin === $user->getRole()
            ? 'admin_invoices'
            : 'cabinet_invoices');
    }

    private function settled(Invoice $invoice): void
    {
        $this->own($invoice);

        if (null === $invoice->getActNumber()) {
            throw $this->createNotFoundException();
        }
    }

    private function owned(?User $owner): void
    {
        $user = $this->getUser();

        if ($user instanceof User && (Role::Admin === $user->getRole() || $user === $owner)) {
            return;
        }

        throw $this->createNotFoundException();
    }

    /** @param array<string, mixed> $context */
    private function preview(string $document, array $context): Response
    {
        return $this->render('@Invoices/document/preview.html.twig', $context + ['document' => $document]);
    }

    private function download(string $body, string $template, string|TranslatableInterface $number): Response
    {
        return PdfDocuments::response($body, $this->documents->fileName($template, $number), HeaderUtils::DISPOSITION_ATTACHMENT);
    }
}
