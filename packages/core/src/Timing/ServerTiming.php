<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

// ACMS-CORE-1389
#[AsEventListener(event: KernelEvents::RESPONSE, priority: self::LAST)]
final readonly class ServerTiming
{
    public const HEADER = 'Server-Timing';

    private const LAST = -4096;
    private const MILLISECONDS = 1000;

    public function __construct(
        private Timings $timings,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $total = (microtime(true) - (float) $request->server->get('REQUEST_TIME_FLOAT')) * self::MILLISECONDS;
        $metrics = [];
        foreach (['total' => $total] + $this->timings->shares() as $name => $duration) {
            $metrics[] = \sprintf('%s;dur=%.1F', $name, $duration);
        }

        $route = $request->attributes->get('_route');
        if (\is_string($route)) {
            $metrics[] = 'route;desc='.HeaderUtils::quote($route);
        }

        $event->getResponse()->headers->set(self::HEADER, implode(', ', $metrics));
    }
}
