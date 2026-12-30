<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Controller\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Invoices\Bank;
use AdzerCMS\Invoices\Controller\Cabinet\InvoiceController as CabinetInvoices;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InvoiceRows;
use AdzerCMS\Invoices\Invoices;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

#[Route('/admin')]
#[IsGranted(Role::ADMIN)]
final class InvoiceController extends AbstractController
{
    public function __construct(
        private readonly Invoices $invoices,
        private readonly InvoiceRows $rows,
        private readonly Bank $bank,
    ) {
    }

    #[Route('/invoices', name: 'admin_invoices', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $now = now();
        $period = Period::ledger($request, $now);
        $context = $this->rows->listing(
            $request,
            'admin_invoices',
            null,
            $period,
            $period->filters((int) $now->format('Y') - 1, $now),
            operator: true,
        );

        return $this->listed($request, InvoiceRows::TEMPLATE, $context + ['tab' => 'invoices']);
    }

    #[Route('/invoices/acts', name: 'admin_invoice_acts', methods: ['GET'])]
    public function acts(Request $request): Response
    {
        $now = now();
        $period = Period::ledger($request, $now);

        return $this->listed($request, InvoiceRows::ACTS, $this->rows->acts(
            $request,
            'admin_invoice_acts',
            null,
            $period,
            $period->filters((int) $now->format('Y') - 1, $now),
        ) + ['tab' => 'acts']);
    }

    #[Route('/invoices/{id}/pay', name: 'admin_invoice_pay', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function pay(Invoice $invoice, Request $request, Once $once): Response
    {
        $back = $this->redirect(Back::of($request, $this->generateUrl('admin_invoices')));

        $refusal = $once->act('invoice.pay', [$invoice->getId()], fn (): ?Refusal => $this->invoices->pay($invoice));
        $this->addFlash(...null === $refusal
            ? ['success', t('invoices.flash.paid', ['number' => $invoice->getNumber(), 'amount' => Money::rubles($invoice->getAmount())])]
            : ['error', $refusal->reason]);

        return $back;
    }

    #[Route('/invoices/{id}/cancel', name: 'admin_invoice_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Invoice $invoice, Request $request): Response
    {
        $refusal = $this->invoices->cancel($invoice);
        $this->addFlash(...null === $refusal
            ? ['success', t('invoices.flash.cancelled', ['number' => $invoice->getNumber()])]
            : ['error', $refusal->reason]);

        return $this->redirect(Back::of($request, $this->generateUrl('admin_invoices')));
    }

    #[Route('/users/{id}/invoice', name: 'admin_user_invoice_form', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function form(User $user): Response
    {
        return $this->render('@Invoices/_invoice_form.html.twig', [
            'action' => 'admin_user_invoice',
            'params' => ['id' => $user->getId()],
            'payers' => $this->invoices->payers($user),
            'sellers' => $this->invoices->sellers(),
            'named' => $this->invoices->asksPurpose(),
            'amount' => null,
            'suggested' => $this->invoices->suggested($user),
        ]);
    }

    #[Route('/users/{id}/invoice', name: 'admin_user_invoice', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function issue(User $user, Request $request, Once $once, Entries $entries): Response
    {
        $outcome = CabinetInvoices::issued($this->invoices, $user, $request, $once, $this->invoices->asksPurpose());

        if ($outcome instanceof Invoice) {
            $this->addFlash('success', t('invoices.flash.issued', ['number' => $outcome->getNumber()]));

            return $this->redirectToRoute('invoice_show', ['id' => $outcome->getId()]);
        }

        $this->addFlash('error', $outcome->reason);

        return $this->redirect(Back::of($request, $entries->url(AdminEntry::User, ['id' => $user->getId()]) ?? $this->generateUrl('admin_invoices')));
    }

    /** @param array<string, mixed> $context */
    private function listed(Request $request, string $template, array $context): Response
    {
        return $request->headers->has('HX-Request')
            ? $this->render($template, $context)
            : $this->render('@Invoices/admin/invoices.html.twig', $context + ['template' => $template, 'bank' => null !== $this->bank->module()]);
    }
}
