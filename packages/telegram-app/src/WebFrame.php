<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\TelegramApp\Controller\EntryController;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Twig\Environment;

final readonly class WebFrame implements ContentSource
{
    private const ORIGIN = 'https://web.telegram.org';
    private const BEFORE_CONTENT_POLICY = 16;

    public function __construct(private Environment $twig)
    {
    }

    public function sources(Request $request): array
    {
        $entry = \in_array($request->attributes->get('_route'), [EntryController::ENTRY, EntryController::OPEN], true);

        return $entry || self::holds($request) ? [self::FRAME_ANCESTORS => [self::ORIGIN]] : [];
    }

    #[AsEventListener(priority: self::BEFORE_CONTENT_POLICY)]
    public function leave(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$event->isMainRequest() || !$response instanceof RedirectResponse || !self::holds($event->getRequest())) {
            return;
        }

        $url = $response->getTargetUrl();
        $host = parse_url($url, \PHP_URL_HOST);
        if (\is_string($host) && $host !== $event->getRequest()->getHost()) {
            $event->setResponse(new Response($this->twig->render('@TelegramApp/leave.html.twig', ['url' => $url, 'host' => $host])));
        }
    }

    private static function holds(Request $request): bool
    {
        return TelegramApp::SERVICE === Embedded::app($request) && Embedded::framed($request);
    }
}
