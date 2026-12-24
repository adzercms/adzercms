<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Controller\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Attachment\Attachments;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Leads\Billing;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Entity\LeadAttachment;
use AdzerCMS\Leads\Handling;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\LeadExport;
use AdzerCMS\Leads\LeadPage;
use AdzerCMS\Leads\LeadRows;
use AdzerCMS\Leads\Offer;
use AdzerCMS\Leads\Slice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/leads')]
#[IsGranted(Role::ADMIN)]
final class LeadController extends AbstractController
{
    public const LEAD = 'admin_lead';

    private const LIST = 'admin_leads';

    public function __construct(
        private readonly LeadRows $rows,
        private readonly LeadExport $export,
        private readonly Attachments $files,
        private readonly Intake $intake,
        private readonly LeadPage $page,
        private readonly Handling $handling,
        private readonly Offer $offer,
        private readonly Billing $billing,
        private readonly EntityManagerInterface $em,
        private readonly GuardedSave $saves,
    ) {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $context = $this->rows->listing($request, self::LIST, Slice::LISTING);

        if ($request->headers->has('HX-Request')) {
            return $this->render('@Leads/admin/_listing.html.twig', $context);
        }

        return $this->render('@Leads/admin/leads.html.twig', $context);
    }

    #[Route('/export', name: 'admin_leads_export', methods: ['GET'])]
    public function export(Request $request): StreamedResponse
    {
        return $this->export->response($request, self::LIST, Slice::LISTING);
    }

    #[Route('/attachment/{id}', name: 'admin_lead_attachment', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function attachment(LeadAttachment $attachment): Response
    {
        return $this->files->response($attachment);
    }

    #[Route('/new', name: 'admin_lead_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $refusals = [];

        if ($request->isMethod('POST')) {
            $outcome = $this->intake->add($request->request);

            if ($outcome instanceof Lead) {
                $this->addFlash('success', t('leads.flash.added', ['number' => $outcome->getId()]));

                return Fragment::go($this->generateUrl(self::LIST));
            }
            $refusals = $outcome;
        }

        return $this->render('@Leads/admin/_new.html.twig', ['input' => $request->request->all(), 'refusals' => $refusals]);
    }

    #[Route('/{id}', name: self::LEAD, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Lead $lead): Response
    {
        return $this->card($lead, [], null);
    }

    #[Route('/{id}', name: 'admin_lead_save', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function save(Lead $lead, #[CurrentUser] User $user, Request $request): Response
    {
        $refusals = $this->guarded($lead, Handling::stored(...), fn (): array => $this->handling->save($lead, $user, $request->request));
        if ([] !== $refusals) {
            return $this->card($lead, $refusals, $request->request->all());
        }
        $this->addFlash('success', t('leads.flash.saved', ['number' => $lead->getId()]));

        return $this->redirectToRoute(self::LEAD, ['id' => $lead->getId()]);
    }

    #[Route('/{id}/close', name: 'admin_lead_close', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function close(Lead $lead, #[CurrentUser] User $user, Request $request): Response
    {
        $refusals = [];

        if ($request->isMethod('POST')) {
            $refusals = $this->guarded($lead, Handling::closed(...), fn (): array => $this->handling->close($lead, $user, $request->request));

            if ([] === $refusals) {
                $this->addFlash('success', t('leads.flash.closed', ['number' => $lead->getId()]));

                return Fragment::go($this->generateUrl(self::LIST));
            }
        }

        return $this->render('@Leads/admin/_close.html.twig', $this->page->closing($lead, $refusals, $request->request->all()));
    }

    #[Route('/{id}/note', name: 'admin_lead_note', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function note(Lead $lead, #[CurrentUser] User $user, Request $request): Response
    {
        $refusal = $this->handling->note($lead, $user, $request->request->getString(Handling::NOTE));
        $this->addFlash(...null === $refusal ? ['success', t('leads.flash.noted')] : ['error', $refusal->reason]);

        return $this->redirectToRoute(self::LEAD, ['id' => $lead->getId()]);
    }

    #[Route('/{id}/offer', name: 'admin_lead_offer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function offer(Lead $lead): Response
    {
        if (!$this->offer->available()) {
            throw $this->createNotFoundException();
        }

        return $this->offer->response($lead);
    }

    #[Route('/{id}/bill', name: 'admin_lead_bill', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function bill(Lead $lead, #[CurrentUser] User $user): Response
    {
        $refusal = $this->saves->record($lead, static fn (): Stored => Billing::stored($lead), fn (): ?Refusal => $this->billing->issue($lead, $user), self::LEAD, ['id' => (int) $lead->getId()]);
        $this->addFlash(...null === $refusal ? ['success', t('leads.flash.billed')] : ['error', $refusal->reason]);

        return $this->redirectToRoute(self::LEAD, ['id' => $lead->getId()]);
    }

    #[Route('/{id}/drop', name: 'admin_lead_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(Lead $lead): Response
    {
        $number = $lead->getId();
        if ([] !== $lead->getPaymentIds()) {
            $this->addFlash('error', t('leads.refusal.drop'));

            return $this->redirectToRoute(self::LEAD, ['id' => $number]);
        }

        $this->em->remove($lead);
        $this->em->flush();
        $this->addFlash('success', t('leads.flash.dropped', ['number' => $number]));

        return $this->redirectToRoute(self::LIST);
    }

    /**
     * @param \Closure(Lead): Stored             $stored
     * @param \Closure(): array<string, Refusal> $save
     *
     * @return array<string, Refusal>
     */
    private function guarded(Lead $lead, \Closure $stored, \Closure $save): array
    {
        return StaleGuard::fields($this->billing->held($lead, fn (): array|Refusal => $this->saves->record($lead, static fn (): Stored => $stored($lead), $save, self::LEAD, ['id' => (int) $lead->getId()])));
    }

    /**
     * @param array<string, Refusal>    $refusals
     * @param array<string, mixed>|null $input
     */
    private function card(Lead $lead, array $refusals, ?array $input): Response
    {
        return $this->render('@Leads/admin/lead.html.twig', $this->page->context($lead, $refusals, $input), new Response(status: [] === $refusals ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
