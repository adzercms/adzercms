<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Text;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Back;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Clock\now;

#[AsEventListener(event: KernelEvents::REQUEST, method: 'request')]
#[AsEventListener(event: KernelEvents::RESPONSE, method: 'response', priority: self::LAST)]
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'release')]
#[AsEventListener(event: ConsoleEvents::TERMINATE, method: 'release')]
final class TextPlaces implements ResetInterface
{
    private const LAST = -2048;
    private const HTML = 'text/html';
    private const FRAGMENT = 'HX-Request';
    private const CURRENT = 'HX-Current-URL';

    private bool $page = false;

    /** @var array<string, array{PlaceKind, string, ?string, ?string, bool, list<array{string, string}>}> */
    private array $marks = [];

    public function __construct(
        private readonly ShownTexts $texts,
        private readonly TextPlaceRepository $places,
        private readonly Security $security,
        private readonly Hosts $hosts,
        private readonly RouterInterface $router,
        #[Autowire(env: 'DATABASE_URL')]
        private readonly string $database,
    ) {
    }

    public function request(RequestEvent $event): void
    {
        if ($event->isMainRequest() && !$this->page && $event->getRequest()->isMethod(Request::METHOD_GET)) {
            $this->texts->open();
            $this->page = true;
        }
    }

    public function response(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->page) {
            return;
        }

        $this->page = false;
        $keys = $this->texts->close();
        $request = $event->getRequest();
        $response = $event->getResponse();
        $route = $request->attributes->get('_route');
        if ([] === $keys || !\is_string($route) || !$response->isSuccessful() || !str_starts_with((string) $response->headers->get('Content-Type'), self::HTML)) {
            return;
        }
        if (!$response->headers->hasCacheControlDirective('public') && !$this->security->isGranted(Role::ADMIN)) {
            return;
        }

        $part = $request->headers->has(self::FRAGMENT);
        $url = self::path($request, $part ? Back::local((string) $request->headers->get(self::CURRENT)) : $request->getRequestUri());
        $page = $part && null !== $url ? Hosts::find($this->router, $this->router->getContext(), $url)['_route'] ?? null : $route;
        if (null !== $url && \is_string($page)) {
            $this->mark($part ? PlaceKind::Part : PlaceKind::Page, $route, $page, $url, $this->hosts->isSite($request->getHost()), $keys);
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $render
     *
     * @return T
     */
    public function notice(string $event, bool $markup, \Closure $render): mixed
    {
        $this->texts->open();
        try {
            $result = $render();
        } finally {
            $keys = $this->texts->close();
        }
        $this->mark($markup ? PlaceKind::Letter : PlaceKind::Notice, $event, null, null, false, $keys);

        return $result;
    }

    public function release(): void
    {
        $marks = $this->marks;
        $this->marks = [];
        if ('' === $this->database) {
            return;
        }

        $now = now();
        try {
            foreach ($marks as [$kind, $place, $page, $url, $site, $keys]) {
                $this->places->confirm($kind, $place, $page, $url, $site, $keys, $now);
            }
        } catch (ConnectionException|TableNotFoundException) {
            return;
        }
    }

    public function reset(): void
    {
        $this->page = false;
        $this->marks = [];
    }

    /** @param list<array{string, string}> $keys */
    private function mark(PlaceKind $kind, string $place, ?string $page, ?string $url, bool $site, array $keys): void
    {
        if ([] !== $keys) {
            $this->marks[$kind->value."\0".$place."\0".$url] = [$kind, $place, $page, $url, $site, $keys];
        }
    }

    private static function path(Request $request, ?string $uri): ?string
    {
        if (null === $uri) {
            return null;
        }

        $base = $request->getBaseUrl();

        return '' !== $base && str_starts_with($uri, $base) ? substr($uri, \strlen($base)) : $uri;
    }
}
