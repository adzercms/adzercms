<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Controller;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\Checkout;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderPage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/shop', defaults: [Hosts::ROLE => Hosts::SITE])]
final class CheckoutController extends AbstractController
{
    public const CART = 'shop_cart';
    public const TAKE = 'shop_order_take';
    public const ORDER = 'shop_order';

    public function __construct(
        private readonly Cart $cart,
        private readonly Checkout $checkout,
        private readonly OrderPage $page,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/cart', name: self::CART, methods: ['GET'])]
    public function cart(#[CurrentUser] ?User $user): Response
    {
        return $this->render('@Shop/cart.html.twig', $this->checkout->form($this->cart->lines(), $user));
    }

    #[Route('/order', name: self::TAKE, methods: ['POST'])]
    public function take(Request $request, #[CurrentUser] ?User $user): Response
    {
        $placed = $this->checkout->placed($request);
        if (null !== $placed) {
            return $this->page->open($placed);
        }

        $order = $this->checkout->take($request, $user, $this->cart->lines());
        if (\is_array($order)) {
            return $this->render('@Shop/cart.html.twig', $this->checkout->form($this->cart->lines(), $user, $request->request, $order), new Response(status: Checkout::recounts($request) ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        }
        if (null !== $order) {
            $this->cart->clear();
        }

        return $this->page->taken($order);
    }

    #[Route('/order/{key}', name: self::ORDER, requirements: ['key' => '[0-9a-f]{32}'], methods: ['GET'])]
    public function order(string $key): Response
    {
        $order = $this->found($key);

        return $this->render('@Shop/order.html.twig', ['order' => $order, 'payable' => $this->page->payable($order)]);
    }

    #[Route('/order/{key}/pay', name: 'shop_order_pay', requirements: ['key' => '[0-9a-f]{32}'], methods: ['POST'])]
    public function pay(string $key): Response
    {
        return $this->page->open($this->found($key));
    }

    private function found(string $key): Order
    {
        return $this->em->getRepository(Order::class)->findOneBy(['key' => $key]) ?? throw $this->createNotFoundException();
    }
}
