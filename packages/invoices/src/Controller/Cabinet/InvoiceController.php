<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Controller\Cabinet;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InvoiceRows;
use AdzerCMS\Invoices\Invoices;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Organizations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

#[IsGranted(Role::USER)]
final class InvoiceController extends AbstractController
{
    public function __construct(
        private readonly Invoices $invoices,
        private readonly InvoiceRows $rows,
    ) {
    }

    #[Route('/invoices', name: 'cabinet_invoices', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $this->open();
        $now = now();
        $period = Period::ledger($request, $now);
        $context = $this->rows->listing($request, 'cabinet_invoices', $user, $period, $period->filters((int) $now->format('Y') - 1, $now)) + [
            'actions' => [[] === $this->invoices->payers($user)
                ? Organizations::adding(Organizations::MINE)
                : ['route' => 'cabinet_invoice_form', 'params' => [], 'label' => t('invoices.action.issue')]],
        ];

        return $this->listed($request, $user, InvoiceRows::TEMPLATE, $context + ['tab' => 'invoices']);
    }

    #[Route('/invoices/acts', name: 'cabinet_invoice_acts', methods: ['GET'])]
    public function acts(#[CurrentUser] User $user, Request $request): Response
    {
        $this->open();
        $now = now();
        $period = Period::ledger($request, $now);

        return $this->listed($request, $user, InvoiceRows::ACTS, $this->rows->acts(
            $request,
            'cabinet_invoice_acts',
            $user,
            $period,
            $period->filters((int) $now->format('Y') - 1, $now),
        ) + ['tab' => 'acts']);
    }

    #[Route('/invoices/new', name: 'cabinet_invoice_form', methods: ['GET'])]
    public function form(#[CurrentUser] User $user, Request $request): Response
    {
        $this->open();
        $amount = Money::parse($request->query->getString('amount'));

        return $this->render('@Invoices/_invoice_form.html.twig', [
            'action' => 'cabinet_invoice_new',
            'params' => [],
            'payers' => $this->invoices->payers($user),
            'sellers' => $this->invoices->sellers(),
            'named' => false,
            'amount' => null !== $amount && Money::isPositive($amount) ? $amount : null,
            'suggested' => $this->invoices->suggested($user),
        ]);
    }

    #[Route('/invoices/new', name: 'cabinet_invoice_new', methods: ['POST'])]
    public function issue(#[CurrentUser] User $user, Request $request, Once $once): Response
    {
        $this->open();
        $outcome = self::issued($this->invoices, $user, $request, $once);

        if ($outcome instanceof Refusal) {
            $this->addFlash('error', $outcome->reason);

            return $this->redirectToRoute('cabinet_invoices');
        }

        return $this->redirectToRoute('invoice_show', ['id' => $outcome->getId()]);
    }

    #[Route('/invoices/{id}/cancel', name: 'cabinet_invoice_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(#[CurrentUser] User $user, Invoice $invoice, Request $request): Response
    {
        if ($invoice->getUser() !== $user) {
            throw $this->createNotFoundException();
        }

        $refusal = $this->invoices->cancel($invoice);
        $this->addFlash(...null === $refusal
            ? ['success', t('invoices.flash.cancelled', ['number' => $invoice->getNumber()])]
            : ['error', $refusal->reason]);

        return $this->redirect(Back::of($request, $this->generateUrl('cabinet_invoices')));
    }

    public static function issued(Invoices $invoices, User $user, Request $request, Once $once, bool $named = false): Invoice|Refusal
    {
        $purpose = $named ? mb_substr(trim($request->request->getString('purpose')), 0, Invoice::PURPOSE) : null;
        $payer = self::pick($invoices->payers($user), $request->request->getInt('payer'));
        $seller = self::pick($invoices->sellers(), $request->request->getInt('seller'));
        $amount = Money::parse($request->request->getString('amount'));

        return match (true) {
            null === $payer => new Refusal(t('invoices.refusal.no_payer')),
            null === $seller => new Refusal(t('invoices.refusal.no_seller')),
            '' === $purpose => new Refusal(t('invoices.refusal.purpose')),
            null === $amount || !Money::isPositive($amount) => new Refusal(t('invoices.refusal.amount')),
            default => $once->act('invoice.issue', [$user->getId(), $payer->getId(), $amount, $purpose], static fn () => $invoices->issue($user, $payer, $seller, $amount, purpose: $purpose)),
        };
    }

    /** @param array<string, mixed> $context */
    private function listed(Request $request, User $user, string $template, array $context): Response
    {
        return $request->headers->has('HX-Request')
            ? $this->render($template, $context)
            : $this->render('@Invoices/cabinet/invoices.html.twig', $context + ['template' => $template, 'stated' => [] !== $this->invoices->payers($user)]);
    }

    private function open(): void
    {
        if (!$this->invoices->ready()) {
            throw $this->createNotFoundException();
        }
    }

    /** @param list<Organization> $choices */
    private static function pick(array $choices, int $id): ?Organization
    {
        foreach ($choices as $organization) {
            if (0 === $id || $organization->getId() === $id) {
                return $organization;
            }
        }

        return null;
    }
}
