<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE)]
final class KeyedAddress
{
    public const ROUTE = '_keyed';

    private const HEADER = 'Referrer-Policy';
    private const ORIGIN = 'strict-origin';

    public static function matches(Request $request): bool
    {
        return $request->attributes->getBoolean(self::ROUTE);
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (self::matches($event->getRequest())) {
            $event->getResponse()->headers->set(self::HEADER, self::ORIGIN);
        }
    }
}
