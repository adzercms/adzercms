<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Security;

use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

final readonly class ZoneArrival implements AuthenticationSuccessHandlerInterface, AuthenticationFailureHandlerInterface
{
    public const string ROUTE = 'zone_enter';
    public const string TARGET = 'to';
    public const int LIFETIME = 60;

    public function __construct(private Hosts $hosts, private Entries $entries)
    {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): RedirectResponse
    {
        return $this->open($request);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): RedirectResponse
    {
        return $this->open($request);
    }

    private function open(Request $request): RedirectResponse
    {
        return new RedirectResponse($this->hosts->own($request->query->getString(self::TARGET)) ?? $this->entries->site());
    }
}
