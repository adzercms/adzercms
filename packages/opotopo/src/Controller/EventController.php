<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Controller;

use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Opotopo\Order\Connection;
use AdzerCMS\Opotopo\Order\Events;
use AdzerCMS\Opotopo\SellerClient;
use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\Webhooks\WebhookReceiver;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

// ACMS-OTO-0015
#[AsController]
final readonly class EventController
{
    public const ROUTE = 'opotopo_events';

    public function __construct(private SellerClient $seller, private Connection $connection, private Events $events)
    {
    }

    #[Route('/webhook/opotopo', name: self::ROUTE, defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $client = $this->seller->open();
        $secret = $this->connection->secret();
        if (null === $client || '' === $secret) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $headers = [];
        foreach (WebhookReceiver::HEADERS as $name) {
            $headers[$name] = $request->headers->get($name);
        }

        try {
            return new Response('', $this->events->receive($client, $secret, $request->getContent(), $headers)->status());
        } catch (ApiException|ClientExceptionInterface) {
            return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }
}
