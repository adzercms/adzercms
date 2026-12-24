<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Intent;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Organizations\Directory;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Entity\Requisites;
use AdzerCMS\Organizations\OperatorRequisites;
use AdzerCMS\Organizations\OrganizationLink;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route(
    '/organizations/{scope}',
    requirements: ['scope' => Organizations::MINE.'|'.Organizations::OPERATOR.'|\d+', 'id' => '\d+|new'],
)]
#[IsGranted(Role::USER)]
final class OrganizationController extends AbstractController
{
    private const FORM = '@Organizations/_organization_form.html.twig';

    /** @param iterable<OrganizationLink> $links */
    public function __construct(
        private readonly Organizations $organizations,
        private readonly OrganizationRepository $parties,
        private readonly UserRepository $users,
        private readonly Directory $directory,
        private readonly Entries $entries,
        private readonly Intent $intent,
        private readonly GuardedSave $saves,
        #[AutowireIterator(OrganizationLink::class)]
        private readonly iterable $links,
    ) {
    }

    #[Route('/{id}', name: 'organization_form', methods: ['GET', 'POST'])]
    public function form(Request $request, string $scope, string $id): Response
    {
        $organization = $this->organization($scope, $id);

        if (!$request->isMethod('POST')) {
            $context = $this->context($organization, $scope, $id, Organizations::values($organization), null, null);

            return null === $organization->getId()
                ? $this->render('@Organizations/_organization_dialog.html.twig', $context)
                : $this->render('@Organizations/organization.html.twig', $context + ['listing' => $this->listing($scope)]);
        }

        $added = null === $organization->getId();
        $values = Organizations::input($request);
        $save = fn (): ?Refusal => $this->organizations->save($organization, $values, $request);
        $error = $added ? $save() : $this->saves->record($organization, fn (): Stored => $this->organizations->stored($organization), $save, 'organization_form', ['scope' => $scope, 'id' => $id]);

        if (null === $error) {
            $this->addFlash('success', t('organizations.flash.saved'));
            $interrupted = $added && Organizations::MINE === $scope ? $this->intent->take() : null;

            return Fragment::go($interrupted ?? Back::of($request, $this->page($scope, $organization)));
        }

        return $this->render(self::FORM, $this->context($organization, $scope, $id, $values, $error, $request));
    }

    #[Route('/{id}/lookup', name: 'organization_lookup', methods: ['POST'])]
    public function lookup(Request $request, string $scope, string $id): Response
    {
        $organization = $this->organization($scope, $id);
        $found = $this->asked($request);
        $values = Organizations::hint(Organizations::input($request), $found);
        $context = $this->context($organization, $scope, $id, $values, null, $request);
        $context['notice'] = match (true) {
            null !== $found => null,
            !$this->directory->enabled() => t('organizations.lookup.off'),
            'bank' === $request->request->getString('kind') => t('organizations.lookup.bank'),
            default => t('organizations.lookup.party'),
        };

        return $this->render(self::FORM, $context);
    }

    #[Route('/{id}/drop', name: 'organization_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(string $scope, string $id): Response
    {
        $organization = $this->organization($scope, $id);
        $refusal = $this->organizations->remove($organization);

        if (null !== $refusal) {
            $this->addFlash('error', $refusal->reason);

            return $this->redirect($this->page($scope, $organization));
        }

        $this->addFlash('success', t('organizations.flash.dropped'));

        return $this->redirect($this->listing($scope));
    }

    #[Route('/{id}/facsimile/{kind}', name: 'organization_facsimile', requirements: ['id' => '\d+', 'kind' => 'signature|stamp'], methods: ['POST'])]
    public function facsimile(Request $request, string $scope, string $id, string $kind): Response
    {
        if (Organizations::OPERATOR !== $scope) {
            throw $this->createNotFoundException();
        }

        $organization = $this->organization($scope, $id);
        $file = $request->files->get('image');

        if ($file instanceof File) {
            $refusal = $this->organizations->keepImage($organization, $kind, $file);
            $this->addFlash(null === $refusal ? 'success' : 'error', $refusal->reason ?? t('organizations.flash.image_kept'));
        } else {
            $this->organizations->dropImage($organization, $kind);
            $this->addFlash('success', t('organizations.flash.image_dropped'));
        }

        return $this->redirect($this->page($scope, $organization));
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, mixed>
     */
    private function context(Organization $organization, string $scope, string $id, array $values, ?Refusal $error, ?Request $input): array
    {
        return [
            'fields' => $this->organizations->moduleFields($organization, $input),
            'checks' => $this->organizations->moduleChecks($organization, $input),
            'organization' => $organization,
            'stored' => null === $organization->getId() ? null : $this->organizations->stored($organization),
            'values' => $values,
            'scope' => $scope,
            'id' => $id,
            'owner' => ctype_digit($scope) ? $organization->getUser() : null,
            'operator' => Organizations::OPERATOR === $scope,
            'guided' => Organizations::MINE === $scope && $this->directory->enabled(),
            'directory' => $this->directory->enabled(),
            'notice' => null,
            'error' => $error,
            'links' => array_values(array_filter(array_map(
                static fn (OrganizationLink $link): ?array => $link->link($organization),
                [...$this->links],
            ))),
        ];
    }

    private function asked(Request $request): ?Requisites
    {
        $bank = 'bank' === $request->request->getString('kind');
        $value = trim($request->request->getString($bank ? 'bank_bik' : 'inn'));

        return match (true) {
            '' === $value => null,
            $bank => $this->directory->bank($value),
            default => $this->directory->party($value),
        };
    }

    private function organization(string $scope, string $id): Organization
    {
        $owner = $this->owner($scope);

        if ('new' === $id) {
            return new Organization($owner);
        }

        return $this->parties->findOneBy(['id' => (int) $id, 'user' => $owner]) ?? throw $this->createNotFoundException();
    }

    private function owner(string $scope): ?User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (Organizations::MINE === $scope) {
            return [] === $this->parties->ofOperator(true) ? throw $this->createNotFoundException() : $user;
        }

        if (Role::Admin !== $user->getRole()) {
            throw $this->createAccessDeniedException();
        }

        if (Organizations::OPERATOR === $scope) {
            return null;
        }

        return $this->users->find((int) $scope) ?? throw $this->createNotFoundException();
    }

    private function page(string $scope, Organization $organization): string
    {
        return $this->generateUrl('organization_form', ['scope' => $scope, 'id' => $organization->getId()]);
    }

    private function listing(string $scope): string
    {
        return match ($scope) {
            Organizations::OPERATOR => $this->entries->url(AdminEntry::ModuleSettings, ['key' => OperatorRequisites::key()]) ?? $this->generateUrl('admin_organizations'),
            Organizations::MINE => $this->generateUrl('cabinet_organizations'),
            default => $this->generateUrl('admin_organizations'),
        };
    }
}
