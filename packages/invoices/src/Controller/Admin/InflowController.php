<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Controller\Admin;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\Inflows;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/bank/inflows/{id}', requirements: ['id' => '\d+'])]
#[IsGranted(Role::ADMIN)]
final class InflowController extends AbstractController
{
    public function __construct(
        private readonly Inflows $inflows,
        private readonly InvoiceRepository $records,
    ) {
    }

    #[Route('', name: 'admin_inflow', methods: ['GET'])]
    public function show(Inflow $inflow): Response
    {
        return $this->render('@Invoices/admin/_inflow.html.twig', [
            'inflow' => $inflow,
            'invoices' => $inflow->isWaiting() ? $this->records->payable($inflow->getAmount()) : [],
        ]);
    }

    #[Route('/bind', name: 'admin_inflow_bind', methods: ['POST'])]
    public function bind(Inflow $inflow, Request $request): Response
    {
        $refusal = $this->inflows->bind($inflow, $this->records->find($request->request->getInt('invoice')));
        $this->addFlash(...null === $refusal
            ? ['success', t('invoices.flash.inflow_bound', ['number' => $inflow->getInvoice()?->getNumber()])]
            : ['error', $refusal->reason]);

        return $this->redirect(Back::of($request, $this->generateUrl(BankController::ROUTE)));
    }

    #[Route('/resolve', name: 'admin_inflow_resolve', methods: ['POST'])]
    public function resolve(Inflow $inflow, Request $request): Response
    {
        $refusal = $this->inflows->resolve($inflow);
        $this->addFlash(...null === $refusal ? ['success', t('invoices.flash.inflow_resolved')] : ['error', $refusal->reason]);

        return $this->redirect(Back::of($request, $this->generateUrl(BankController::ROUTE)));
    }
}
