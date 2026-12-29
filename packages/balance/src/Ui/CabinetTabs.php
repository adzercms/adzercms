<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Currencies;
use AdzerCMS\Balance\Operations;
use AdzerCMS\Balance\Places;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\Balance\TopUpSums;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Symfony\Component\Translation\t;

final readonly class CabinetTabs implements Tabs
{
    public const TOP_UP = 'top_up';
    public const HISTORY = 'history';

    public function __construct(
        private UserRepository $users,
        private TopUps $topUps,
        private TopUpSums $sums,
        private Currencies $currencies,
        private PaymentService $payments,
        private Operations $operations,
    ) {
    }

    public function page(): string
    {
        return Places::CABINET;
    }

    public function tabs(?int $subject): array
    {
        return [
            new Tab(self::TOP_UP, t('balance.tab.top_up'), 100),
            new Tab(self::HISTORY, t('balance.tab.history'), 300),
        ];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $user = $this->users->find((int) $subject) ?? throw new NotFoundHttpException();

        if (self::HISTORY === $key) {
            return ['template' => Operations::TEMPLATE, 'context' => $this->operations->listing($request, BalanceController::PAGE, $user, $sticky)];
        }

        $amount = $this->topUps->suggested($user, Money::parse($request->query->getString('amount')));

        return ['template' => '@Balance/cabinet/_top_up.html.twig', 'context' => [
            'user' => $user,
            'closed' => $this->topUps->closed(),
            'amount' => $amount,
            'charge' => $this->currencies->native() ? null : $this->topUps->charge($amount),
            'minimum' => $this->topUps->minimum(),
            'presets' => $this->topUps->presets(),
            'methods' => $this->payments->methods(),
            'contactless' => $this->topUps->contactless($user),
            'awaiting' => array_map(fn (Payment $payment): array => ['payment' => $payment] + $this->sums->credited($payment), $this->topUps->awaiting($user)),
        ]];
    }
}
