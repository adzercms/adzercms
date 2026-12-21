<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Controller\Admin;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Invoices\Bank;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\ConsentBank;
use AdzerCMS\Invoices\InflowState;
use AdzerCMS\Invoices\Repository\InflowRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/admin/bank')]
#[IsGranted(Role::ADMIN)]
final class BankController extends AbstractController
{
    public const ROUTE = 'admin_bank';
    public const CALLBACK = 'admin_bank_callback';
    public const LINK = 'link';
    public const RECORD = 'record';

    private const INFLOWS = 'inflows';
    private const STATE = 'bank_consent_state';
    private const INFLOW_STATE = 'state';

    public function __construct(
        private readonly Bank $bank,
        private readonly InflowRepository $inflows,
    ) {
    }

    #[Route('', name: self::ROUTE, methods: ['GET'])]
    public function index(Request $request): Response
    {
        if (self::LINK === $request->query->get('tab')) {
            return $this->render('@Invoices/admin/bank.html.twig', [
                'tab' => self::LINK,
                'link' => $this->bank->link() ?? throw $this->createNotFoundException(),
            ]);
        }

        if (null === $this->bank->module()) {
            throw $this->createNotFoundException();
        }

        $table = Table::of($request, self::ROUTE, [
            Column::of('day', t('invoices.inflow_column.day'), 'f.day'),
            Column::of('amount', t('invoices.inflow_column.amount'), 'f.amount'),
            Column::of('payer', t('invoices.inflow_column.payer'), 'f.payerName')->aside(),
            Column::of('purpose', t('invoices.inflow_column.purpose'), 'f.purpose')->aside(),
            Column::of(self::INFLOW_STATE, t('core.column.status'), 'f.state'),
        ], 'day', t('invoices.inflow_empty'), false, filters: [
            Filter::search(),
            Filter::cases(self::INFLOW_STATE, t('core.column.status'), InflowState::cases())->on('f.state'),
        ]);

        $builder = $this->inflows->searchQuery($table->term());
        $table->apply($builder);
        $context = [
            'tab' => self::INFLOWS,
            'table' => $table,
            'rows' => $table->paginate($builder->addOrderBy('f.id', \SortDirection::Descending)->getQuery()),
        ];

        if ($request->headers->has('HX-Request')) {
            return $this->render('@Invoices/admin/_inflows.html.twig', $context);
        }

        $record = $request->query->getInt(self::RECORD);

        return $this->render('@Invoices/admin/bank.html.twig', [
            ...$context,
            'opened_record' => 0 === $record ? null : $this->generateUrl('admin_inflow', ['id' => $record]),
        ]);
    }

    #[Route('/consent', name: 'admin_bank_consent', methods: ['POST'])]
    public function consent(Request $request): Response
    {
        $state = bin2hex(random_bytes(16));

        try {
            $url = $this->consenting()->consent($state, $this->returnUrl());
        } catch (BankFailed $failure) {
            return $this->back('error', $failure->reason);
        }

        $request->getSession()->set(self::STATE, $state);

        return $this->redirect($url);
    }

    #[Route('/callback', name: self::CALLBACK, methods: ['GET'])]
    public function callback(Request $request): Response
    {
        $bank = $this->consenting();
        $state = $request->getSession()->remove(self::STATE);
        $code = $request->query->getString('code');

        if (!\is_string($state) || !hash_equals($state, $request->query->getString('state'))) {
            return $this->back('error', t('invoices.bank.state'));
        }
        if ('' === $code) {
            return $this->back('error', t('invoices.bank.denied', [
                'reason' => $request->query->getString('error_description') ?: $request->query->getString('error'),
            ]));
        }

        try {
            $bank->accept($code, $this->returnUrl());
        } catch (BankFailed $failure) {
            $this->bank->failed($failure);

            return $this->back('error', $failure->reason);
        }

        $this->bank->recovered();

        return $this->back('success', t('invoices.bank.consented'));
    }

    private function consenting(): ConsentBank
    {
        $module = $this->bank->module();

        return $module instanceof ConsentBank ? $module : throw $this->createNotFoundException();
    }

    private function returnUrl(): string
    {
        return $this->generateUrl(self::CALLBACK, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function back(string $kind, TranslatableInterface $message): Response
    {
        $this->addFlash($kind, $message);

        return $this->redirectToRoute(self::ROUTE, ['tab' => self::LINK]);
    }
}
