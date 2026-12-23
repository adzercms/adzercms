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
    private const START = 'tgWebAppStartParam';
    private const BEFORE_CONTENT_POLICY = 16;

    public function __construct(private Environment $twig, private Relay $relay)
    {
    }

    public function sources(Request $request): array
    {
        $route = $request->attributes->get('_route');
        $site = EntryController::ENTRY === $route ? $this->relay->site($request->query->getString(self::START)) : null;

        return (EntryController::ENTRY === $route || EntryController::OPEN === $route || self::holds($request) ? [self::FRAME_ANCESTORS => [self::ORIGIN]] : [])
            + (null === $site ? [] : [self::FORM => [$site]]);
    }

    #[AsEventListener(priority: self::BEFORE_CONTENT_POLICY)]
    public function leave(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $passed = EntryController::OPEN === $event->getRequest()->attributes->get('_route');
        if ($passed || !$event->isMainRequest() || !$response instanceof RedirectResponse || !self::holds($event->getRequest())) {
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
