<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Http;

use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Tests\ErrorDigest;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ErrorDigestTest extends WebTestCase
{
    use Container;

    private const DEPTH = 20000;

    #[Group('ACMS-TEST-0206')]
    public function testRequestFailedInACircleOfCallsTellsItsCausesWithTheNearestFrames(): void
    {
        $client = self::createClient();
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(KernelEvents::REQUEST, static function (RequestEvent $event): void {
            if ($event->isMainRequest()) {
                throw new \RuntimeException('page <b>', 0, self::deep(self::DEPTH));
            }
        }, \PHP_INT_MAX);

        $client->request('GET', '/');

        $page = (string) $client->getResponse()->getContent();
        self::assertSame(['page%20%3Cb%3E', rawurlencode(__FILE__)], [
            $client->getResponse()->headers->get('X-Debug-Exception'),
            strstr((string) $client->getResponse()->headers->get('X-Debug-Exception-File'), ':', true),
        ]);
        self::assertStringContainsString('RuntimeException: page &lt;b&gt;', $page);
        self::assertStringContainsString('LogicException: circle', $page);
        self::assertSame(ErrorDigest::FRAMES, substr_count($page, '::deep('), 'a circle of calls is told by its nearest frames');
    }

    private static function deep(int $depth): \LogicException
    {
        return 0 === $depth ? new \LogicException('circle') : self::deep($depth - 1);
    }
}
