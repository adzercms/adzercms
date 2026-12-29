<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Account\RegistrationLink;
use AdzerCMS\Core\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsEventListener]
final readonly class Arrival implements AccountPolicy, RegistrationLink
{
    private const string SESSION = 'referrals.code';

    public function __construct(private Invites $invites, private RequestStack $requests)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod(Request::METHOD_GET) || !$request->hasSession()) {
            return;
        }

        $code = $request->query->all()[Invites::QUERY] ?? null;
        if (\is_string($code) && '' !== $code && null !== $this->invites->owner($code)) {
            $request->getSession()->set(self::SESSION, $code);
        }
    }

    public function parameters(): array
    {
        $code = $this->code();

        return null === $code ? [] : [Invites::QUERY => $code];
    }

    public function registration(): bool
    {
        return false;
    }

    public function registered(User $user): void
    {
        $code = $this->code();
        $inviter = null === $code ? null : $this->invites->owner($code);
        if (null !== $inviter) {
            $this->invites->bind($user, $inviter);
        }
    }

    public function deletion(): bool
    {
        return false;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function removalRefusals(User ...$users): array
    {
        return [];
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        return null;
    }

    private function code(): ?string
    {
        $request = $this->requests->getMainRequest();
        $code = true === $request?->hasSession() ? $request->getSession()->get(self::SESSION) : null;

        return \is_string($code) ? $code : null;
    }
}
