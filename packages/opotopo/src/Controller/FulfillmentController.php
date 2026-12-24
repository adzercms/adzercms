<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Once;
use AdzerCMS\Core\Ui\PdfDocuments;
use AdzerCMS\Opotopo\Entity\Fulfillment;
use AdzerCMS\Opotopo\Order\Dispatch;
use AdzerCMS\Opotopo\Order\Fulfillments;
use Opotopo\SellerApi\Api\Model\FulfillmentAction;
use Opotopo\SellerApi\Orders\DispatchForm;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0022
#[Route('/admin/opotopo/orders/{id}', requirements: ['id' => Requirement::UUID])]
#[IsGranted(Role::ADMIN)]
final class FulfillmentController extends AbstractController
{
    public const CODE = 'code';
    public const REASON = 'reason';

    public function __construct(private readonly Fulfillments $fulfillments, private readonly Once $once)
    {
    }

    #[Route('/dispatch', name: 'admin_opotopo_dispatch', methods: ['GET', 'POST'])]
    public function dispatch(Fulfillment $fulfillment, Request $request): Response
    {
        $current = $this->fulfillments->read($fulfillment);
        if ($current instanceof Refusal) {
            return $this->render('@Opotopo/_dispatch.html.twig', ['fulfillment' => $fulfillment, 'refusal' => $current]);
        }
        if (!$fulfillment->can(FulfillmentAction::DISPATCH)) {
            return $this->done('warning', t('opotopo.fulfillment.changed'));
        }

        $form = Dispatch::of($current);
        $refusal = null;
        if ($request->isMethod('POST')) {
            $form = $form->sent($request->request);
            if (!$request->request->has(Dispatch::ADD)) {
                $sent = $form->request($current);
                $done = t('opotopo.dispatch.done', ['step' => $fulfillment->getStep()]);
                $refusal = $sent instanceof Refusal ? $sent : $this->act('dispatch', $fulfillment, json_encode($sent, \JSON_THROW_ON_ERROR), fn (): ?Refusal => $this->fulfillments->dispatch($fulfillment, $sent));
                if (null === $refusal) {
                    return $this->done('success', $done);
                }
            }
        }

        return $this->render('@Opotopo/_dispatch.html.twig', [
            'fulfillment' => $fulfillment,
            'form' => $form,
            'points' => $fulfillment->isCarried() ? $this->fulfillments->points($fulfillment) : [],
            'refusal' => $refusal,
        ]);
    }

    #[Route('/hand-over', name: 'admin_opotopo_hand_over', methods: ['GET', 'POST'])]
    public function handOver(Fulfillment $fulfillment, Request $request): Response
    {
        $refusal = null;
        if ($request->isMethod('POST')) {
            $code = trim($request->request->getString(self::CODE));
            $refusal = $this->act('hand_over', $fulfillment, $code, fn (): ?Refusal => $this->fulfillments->handOver($fulfillment, $code));
            if (null === $refusal) {
                return $this->done('success', t('opotopo.hand_over.done'));
            }
        }

        return $this->render('@Opotopo/_hand_over.html.twig', ['fulfillment' => $fulfillment, 'refusal' => $refusal]);
    }

    #[Route('/cancel', name: 'admin_opotopo_cancel', methods: ['GET', 'POST'])]
    public function cancel(Fulfillment $fulfillment, Request $request): Response
    {
        $reason = trim($request->request->getString(self::REASON));
        $refusal = null;
        if ($request->isMethod('POST')) {
            $refusal = $this->act('cancel', $fulfillment, $reason, fn (): ?Refusal => $this->fulfillments->cancel($fulfillment, $reason));
            if (null === $refusal) {
                return $this->done('success', t('opotopo.cancel.done'));
            }
        }

        return $this->render('@Opotopo/_cancel.html.twig', ['fulfillment' => $fulfillment, 'reason' => $reason, 'refusal' => $refusal]);
    }

    #[Route('/documents/{type}', name: 'admin_opotopo_document', methods: ['GET'])]
    public function document(Fulfillment $fulfillment, string $type, Request $request, TranslatorInterface $translator, Entries $entries): Response
    {
        $shipment = $fulfillment->getShipmentId();
        if (null === $shipment || !\in_array($type, DispatchForm::DOCUMENTS, true)) {
            throw $this->createNotFoundException();
        }

        $file = $this->fulfillments->document($shipment, $type);
        if ($file instanceof Refusal) {
            $this->addFlash('error', $file->reason);

            return $this->redirect(Back::local($request->query->getString(Back::FIELD)) ?? (string) $entries->url(AdminEntry::Dashboard));
        }

        return PdfDocuments::response($file, strtr(trim($translator->trans('opotopo.fulfillment.document', ['type' => $type]).' '.$fulfillment->getTracking()), '/\\', '--').'.pdf');
    }

    /** @param \Closure(): ?Refusal $step */
    private function act(string $action, Fulfillment $fulfillment, string $sent, \Closure $step): ?Refusal
    {
        return $this->once->act('opotopo.'.$action, [$fulfillment->getId(), $sent], $step);
    }

    private function done(string $type, TranslatableInterface $message): Response
    {
        $this->addFlash($type, $message);

        return Fragment::refresh();
    }
}
