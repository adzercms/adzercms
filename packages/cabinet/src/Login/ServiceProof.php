<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Login;

use AdzerCMS\Cabinet\ContactFlash;
use AdzerCMS\Contracts\Login\LoginListener;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Confirmation\ConfirmationService;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Login\Authorizations;
use AdzerCMS\Core\Login\ConnectedServices;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Setting\Secrets;
use AdzerCMS\Core\Ui\Toast;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

final readonly class ServiceProof implements LoginListener
{
    private const FLIGHT = 'cabinet.email.service';

    public function __construct(
        private Authorizations $authorizations,
        private ConnectedServices $services,
        private ConnectedServiceRepository $connected,
        private ConfirmationService $confirmations,
        private Security $security,
        private Secrets $secrets,
        private UrlGeneratorInterface $urls,
        private Toast $toast,
    ) {
    }

    public function key(User $user, string $contact): string
    {
        return $this->secrets->sign('user.'.$user->getId().'.email.'.$contact);
    }

    public function start(User $user, string $service, string $contact, Request $request): string|Refusal
    {
        if (!hash_equals($this->key($user, $contact), $request->query->getString('key'))) {
            return new Refusal(t('cabinet.contact.link'));
        }

        $authorization = $this->authorizations->authorize($service, $request);
        if (\is_string($authorization)) {
            $request->getSession()->set(self::FLIGHT, [$this->authorizations->state($request), $contact]);
        }

        return $authorization;
    }

    public function entered(string $service, Profile $profile, Request $request): ?Response
    {
        $session = $request->getSession();
        $flight = $session->get(self::FLIGHT);
        $user = $this->security->getUser();
        if (!\is_array($flight) || ($flight[0] ?? null) !== $request->query->getString('state') || !$user instanceof User) {
            return null;
        }

        $session->remove(self::FLIGHT);
        $contact = \is_string($flight[1] ?? null) ? $flight[1] : '';
        if ($this->connected->profile($service, $profile->id)?->getUser() !== $user) {
            return $this->back('error', t('cabinet.email.stranger', ['service' => $this->services->name($service)]), 'cabinet_profile_email', ['contact' => $contact]);
        }

        [$kind, $message] = ContactFlash::of($this->confirmations->releaseTo($user, $contact), $contact, $user);

        return $this->back($kind, $message, CabinetEntry::Contacts->route(), CabinetEntry::Contacts->parameters());
    }

    /** @param array<string, string> $parameters */
    private function back(string $kind, TranslatableMessage $message, string $route, array $parameters = []): Response
    {
        $this->toast->show($kind, $message);

        return new RedirectResponse($this->urls->generate($route, $parameters));
    }
}
