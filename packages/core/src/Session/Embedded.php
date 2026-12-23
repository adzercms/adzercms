<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Session;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Twig\Attribute\AsTwigFunction;

final readonly class Embedded
{
    private const APP = '_embedded_app';
    private const FRAMED = '_embedded_framed';
    private const DESTINATION = 'Sec-Fetch-Dest';
    private const FRAME = 'iframe';
    private const BEFORE_SESSION_SAVE = -999;
    private const AFTER_SESSION_COOKIE = -1001;

    public function __construct(private RequestStack $requests)
    {
    }

    public static function open(Request $request, string $app): void
    {
        $session = $request->getSession();
        $session->set(self::APP, $app);
        $session->set(self::FRAMED, self::FRAME === $request->headers->get(self::DESTINATION));
    }

    public static function app(Request $request): ?string
    {
        $app = self::kept($request, self::APP);

        return \is_string($app) ? $app : null;
    }

    public static function framed(Request $request): bool
    {
        return true === self::kept($request, self::FRAMED);
    }

    #[AsTwigFunction('embedded')]
    public function embedded(): bool
    {
        $request = $this->requests->getMainRequest();

        return null !== $request && null !== self::app($request);
    }

    #[AsEventListener(priority: self::BEFORE_SESSION_SAVE)]
    public function recall(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && self::framed($event->getRequest())) {
            $event->getRequest()->attributes->set(self::FRAMED, true);
        }
    }

    #[AsEventListener(priority: self::AFTER_SESSION_COOKIE)]
    public function partition(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get(self::FRAMED)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        foreach ($headers->getCookies() as $cookie) {
            if ($request->getSession()->getName() === $cookie->getName()) {
                $headers->setCookie($cookie->withSameSite(Cookie::SAMESITE_NONE)->withSecure()->withPartitioned());
            }
        }
    }

    private static function kept(Request $request, string $key): mixed
    {
        return $request->hasSession(true) && $request->getSession()->isStarted() ? $request->getSession()->get($key) : null;
    }
}
