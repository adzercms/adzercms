<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Controller\Admin;

use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\MovementEntry;
use AdzerCMS\Balance\Places;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\Balance\Ui\FinanceTabs;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\PageTabs;
use AdzerCMS\Core\Ui\Period;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

#[Route('/admin/finance')]
#[IsGranted(Role::ADMIN)]
final class FinanceController extends AbstractController
{
    public const PAGE = 'admin_finance';

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(Request $request, PageTabs $pages): Response
    {
        $tabs = $pages->of(Places::FINANCE, null);
        $asked = $request->query->getString('tab');
        $tab = isset($tabs[$asked]) ? $asked : (string) array_key_first($tabs);
        $fragment = $pages->render($tabs, $tab, null, $request, ['tab' => $tab]) ?? throw $this->createNotFoundException();

        if ($request->headers->has('HX-Request')) {
            return $this->render($fragment['template'], $fragment['context']);
        }

        return $this->render('@Balance/admin/finance.html.twig', ['tabs' => $tabs, 'tab' => $tab, 'fragment' => $fragment, 'period' => Period::ledger($request, now())->query()]);
    }

    #[Route('/entry/{id}', name: 'admin_finance_entry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function entry(LedgerEntry $entry, Request $request, Ledger $ledger, Once $once): Response
    {
        $fields = $request->request;
        [$amount, $at, $description, $drop] = [$fields->getString('amount'), $fields->getString('at'), trim($fields->getString('description')), $fields->getBoolean('drop')];

        $refusal = $once->act('balance.entry.rework', [$entry->getId(), $amount, $at, $description, $drop], static function () use ($ledger, $entry, $amount, $at, $description, $drop): ?Refusal {
            if ($drop) {
                return $ledger->withdraw($entry);
            }

            $sum = Money::parse($amount);
            $moment = \DateTimeImmutable::createFromFormat(MovementEntry::MOMENT, $at);

            return null === $sum || false === $moment
                ? new Refusal(t('balance.refusal.amend'))
                : $ledger->amend($entry, $sum, $description, $moment);
        });

        return $this->said($request, $refusal, $drop ? t('balance.operation.dropped') : t('balance.operation.amended'));
    }

    #[Route('/entry/{id}/revoke', name: 'admin_finance_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoke(LedgerEntry $entry, Request $request, TopUps $topUps, Once $once): Response
    {
        $done = t('balance.operation.revoked', ['id' => $entry->getId(), 'amount' => Money::of($entry->getAmount(), $entry->getCurrency())]);

        return $this->said($request, $once->act('balance.entry.revoke', [$entry->getId()], static fn (): ?Refusal => $topUps->revoke($entry)), $done);
    }

    private function said(Request $request, ?Refusal $refusal, TranslatableInterface $done): Response
    {
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal->reason ?? $done);

        return $this->redirect(Back::of($request, $this->generateUrl(self::PAGE, ['tab' => FinanceTabs::OPERATIONS])));
    }
}
