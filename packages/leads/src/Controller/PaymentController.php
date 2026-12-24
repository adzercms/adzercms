<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Leads\Bill;
use AdzerCMS\Leads\Billing;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Repository\LeadRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/lead/pay/{key}', requirements: ['key' => '[0-9a-f]{32}'], defaults: [Hosts::ROLE => Hosts::SITE])]
final class PaymentController extends AbstractController
{
    public const PAGE = 'lead_payment';
    public const METHOD = 'method';

    public function __construct(private readonly LeadRepository $leads, private readonly Billing $billing)
    {
    }

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(string $key): Response
    {
        $lead = $this->billed($key);

        return $this->render('@Leads/payment.html.twig', ['lead' => $lead, 'methods' => Bill::Awaiting === $lead->getBill() ? $this->billing->methods() : []]);
    }

    #[Route('', name: 'lead_payment_open', methods: ['POST'])]
    public function open(string $key, Request $request): Response
    {
        $offer = $this->billing->open($this->billed($key), $request->request->getString(self::METHOD));
        if ($offer instanceof Refusal) {
            $this->addFlash('error', $offer->reason);
            $offer = $this->generateUrl(self::PAGE, ['key' => $key]);
        }

        return $this->redirect($offer, Response::HTTP_SEE_OTHER);
    }

    private function billed(string $key): Lead
    {
        $lead = $this->leads->findOneBy(['payKey' => $key]);

        return null === $lead?->getBill() ? throw $this->createNotFoundException() : $lead;
    }
}
