<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Controller\Cabinet;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Orders;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(Role::USER)]
final class PurchaseController extends AbstractController
{
    public const LIST = 'cabinet_shop_orders';

    #[Route('/cabinet/orders', name: self::LIST, methods: ['GET'])]
    public function index(#[CurrentUser] User $user, Request $request, Orders $orders): Response
    {
        return $this->render($request->headers->has('HX-Request') ? '@Shop/cabinet/_orders.html.twig' : '@Shop/cabinet/orders.html.twig', $orders->bought($user, $request, self::LIST));
    }
}
