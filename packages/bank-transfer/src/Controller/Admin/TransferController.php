<?php

declare(strict_types=1);

namespace AdzerCMS\BankTransfer\Controller\Admin;

use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\PaymentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin/transfers')]
#[IsGranted(Role::ADMIN)]
final class TransferController extends AbstractController
{
    public const LIST = 'admin_bank_transfers';
    public const ENTRY = 'admin_bank_transfer';
    public const CANCEL = 'admin_bank_transfer_cancel';

    private const STATUS = 'status';
    private const AWAITING = [PaymentStatus::Pending, PaymentStatus::Cancelled];

    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly PaymentService $service,
        private readonly UserRepository $users,
    ) {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::of('comment', t('bank_transfer.column.comment'), 'CASE WHEN p.payer IS NULL THEN p.description ELSE p.payer END'),
            Column::of('amount', t('bank_transfer.column.amount'), 'p.amount'),
            Column::of('created', t('bank_transfer.column.created'), 'p.createdAt')->aside(),
            Column::of('expires', t('bank_transfer.column.expires'), 'p.expiresAt'),
            Column::plain('actions'),
        ], 'created', t('bank_transfer.empty'), false, filters: [
            Filter::tabs(self::STATUS, $this->tab(PaymentStatus::Pending), [PaymentStatus::Cancelled->value => $this->tab(PaymentStatus::Cancelled)]),
            Filter::search(),
        ]);

        $builder = $this->payments->ofMethod(BankTransferService::METHOD, PaymentStatus::tryFrom($table->value(self::STATUS)) ?? PaymentStatus::Pending, trim($table->term()));
        $table->apply($builder);

        /** @var list<Payment> $rows */
        $rows = $table->paginate($builder->addOrderBy('p.id', \SortDirection::Descending)->getQuery());

        $comments = [];
        foreach ($rows as $row) {
            $comments[$row->getNumber()] = BankTransferService::comment($row);
        }
        $users = $this->users->identifiedMany(array_values(array_unique($comments)));
        $payers = [];
        foreach ($comments as $number => $comment) {
            if (isset($users[$comment])) {
                $payers[$number] = $users[$comment];
            }
        }

        return $this->render(
            $request->headers->has('HX-Request') ? '@BankTransfer/admin/_transfers.html.twig' : '@BankTransfer/admin/transfers.html.twig',
            ['table' => $table, 'rows' => $rows, 'comments' => $comments, 'payers' => $payers],
        );
    }

    #[Route('/{number}', name: self::ENTRY, requirements: ['number' => '[0-9a-f]{32}'], methods: ['POST'])]
    public function confirm(string $number, Request $request, Once $once): Response
    {
        $payment = $this->transfer($number, self::AWAITING);

        $refusal = $once->act('bank_transfer.confirm', [$number], function () use ($number): null {
            $this->service->conclude(new PaymentCallback($number, PaymentStatus::Confirmed));

            return null;
        });
        $this->addFlash(...null === $refusal ? ['success', t('bank_transfer.confirm.done', [
            'comment' => BankTransferService::comment($payment),
            'amount' => Money::rubles($payment->getAmount()),
        ])] : ['error', $refusal->reason]);

        return $this->redirect(Back::of($request, $this->generateUrl(self::LIST)));
    }

    #[Route('/{number}/cancel', name: self::CANCEL, requirements: ['number' => '[0-9a-f]{32}'], methods: ['POST'])]
    public function cancel(string $number, Request $request): Response
    {
        $payment = $this->transfer($number, [PaymentStatus::Pending]);
        $this->service->cancel($payment);
        $this->addFlash('success', t('bank_transfer.cancel.done', [
            'comment' => BankTransferService::comment($payment),
            'amount' => Money::rubles($payment->getAmount()),
        ]));

        return $this->redirect(Back::of($request, $this->generateUrl(self::LIST)));
    }

    /** @param list<PaymentStatus> $statuses */
    private function transfer(string $number, array $statuses): Payment
    {
        $payment = $this->payments->findByNumber($number);
        if (null === $payment || BankTransferService::METHOD !== $payment->getMethod() || !\in_array($payment->getStatus(), $statuses, true)) {
            throw $this->createNotFoundException();
        }

        return $payment;
    }

    private function tab(PaymentStatus $status): TranslatableInterface
    {
        return t('bank_transfer.tab.'.$status->value, ['count' => $this->payments->countOfMethod(BankTransferService::METHOD, $status)]);
    }
}
