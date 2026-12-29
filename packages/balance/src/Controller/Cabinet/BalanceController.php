<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Controller\Cabinet;

use AdzerCMS\Balance\Places;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Intent;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\PageTabs;
use AdzerCMS\Payments\Entity\Payment;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/payment')]
#[IsGranted(Role::USER)]
final class BalanceController extends AbstractController
{
    public const PAGE = 'cabinet_payment';
    public const ORDER = 'cabinet_payment_order';
    public const CANCEL = 'cabinet_payment_cancel';

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(#[CurrentUser] User $user, Request $request, PageTabs $pages): Response
    {
        $id = (int) $user->getId();
        $tabs = $pages->of(Places::CABINET, $id);
        $asked = $request->query->getString('tab');
        $tab = isset($tabs[$asked]) ? $asked : (string) array_key_first($tabs);
        $fragment = $pages->render($tabs, $tab, $id, $request, ['tab' => $tab]) ?? throw $this->createNotFoundException();

        if ($request->headers->has('HX-Request')) {
            return $this->render($fragment['template'], $fragment['context']);
        }

        return $this->render('@Balance/cabinet/balance.html.twig', ['user' => $user, 'tabs' => $tabs, 'tab' => $tab, 'fragment' => $fragment]);
    }

    #[Route('/charge', name: 'cabinet_payment_charge', methods: ['GET'])]
    public function charge(Request $request, TopUps $topUps): Response
    {
        return $this->render('@Balance/cabinet/_charge.html.twig', ['charge' => $topUps->charge($request->query->getString('amount'))]);
    }

    #[Route('', name: self::ORDER, methods: ['POST'])]
    public function order(#[CurrentUser] User $user, Request $request, TopUps $topUps, Once $once, Intent $intent): Response
    {
        $amount = $request->request->getString('amount');
        $method = $request->request->getString('method');

        $payment = $once->act('balance.top_up', [$user->getId(), $amount, $method], static function () use ($user, $amount, $method, $request, $topUps, $intent): Payment|Refusal {
            $back = $intent->take();
            $payment = $topUps->order($user, $amount, $method, $request->request->has('remember'), $back);
            if ($payment instanceof Refusal && null !== $back) {
                $intent->keep($back);
            }

            return $payment;
        });

        if ($payment instanceof Refusal) {
            $this->addFlash('error', $payment->reason);

            return $this->redirectToRoute(self::PAGE);
        }

        return $this->redirectToRoute('payment_code', ['number' => $payment->getNumber()]);
    }

    #[Route('/{number}/cancel', name: self::CANCEL, requirements: ['number' => '[0-9a-f]{32}'], methods: ['POST'])]
    public function cancel(#[CurrentUser] User $user, string $number, TopUps $topUps): Response
    {
        $refusal = $topUps->cancel($user, $number);
        $this->addFlash(...null === $refusal ? ['success', t('balance.awaiting.cancelled')] : ['error', $refusal->reason]);

        return $this->redirectToRoute(self::PAGE);
    }
}
