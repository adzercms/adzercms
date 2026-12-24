<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Toast;
use AdzerCMS\Shop\Controller\CheckoutController;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Payment\PaidFromPage;
use AdzerCMS\Shop\Payment\PaymentWays;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

final readonly class OrderPage
{
    public function __construct(private PaymentWays $ways, private UrlGeneratorInterface $urls, private Toast $toast)
    {
    }

    public function charge(Order $order): ?string
    {
        return $this->way($order)?->charge($order);
    }

    public function taken(?Order $order): RedirectResponse
    {
        if (null !== $order && null !== $this->way($order)) {
            return $this->open($order);
        }
        $this->toast->show('success', t('shop.flash.ordered'));

        return null === $order ? $this->redirect($this->urls->generate(StorefrontController::PAGE)) : $this->shown($order);
    }

    public function open(Order $order): RedirectResponse
    {
        $offer = $this->way($order)?->offer($order);
        if ($offer instanceof Refusal) {
            $this->toast->show('error', $offer->reason);
        }

        return \is_string($offer) ? $this->redirect($offer) : $this->shown($order);
    }

    private function way(Order $order): ?PaidFromPage
    {
        $way = OrderStatus::AwaitingPayment === $order->getStatus() ? $this->ways->of($order) : null;

        return $way instanceof PaidFromPage ? $way : null;
    }

    private function shown(Order $order): RedirectResponse
    {
        return $this->redirect($this->urls->generate(CheckoutController::ORDER, ['key' => $order->getKey()]));
    }

    private function redirect(string $url): RedirectResponse
    {
        return new RedirectResponse($url, Response::HTTP_SEE_OTHER);
    }
}
