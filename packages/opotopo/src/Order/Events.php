<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Opotopo\Entity\Fulfillment;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Api\IdentityApi;
use Opotopo\SellerApi\Api\Model\FulfillmentItemDto;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Opotopo\SellerApi\Api\Model\WebhookEventType;
use Opotopo\SellerApi\Api\OrderApi;
use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\SellerApiClient;
use Opotopo\SellerApi\Webhooks\FulfillmentStatusChanged;
use Opotopo\SellerApi\Webhooks\PurchaseCreated;
use Opotopo\SellerApi\Webhooks\PurchaseRevoked;
use Opotopo\SellerApi\Webhooks\ReturnStatusChanged;
use Opotopo\SellerApi\Webhooks\WebhookReceiver;
use Opotopo\SellerApi\Webhooks\WebhookResult;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Response;

final readonly class Events
{
    public const TYPES = [
        WebhookEventType::ORDER_PURCHASE_CREATED,
        WebhookEventType::ORDER_PURCHASE_REVOKED,
        WebhookEventType::ORDER_FULFILLMENT_STATUS_CHANGED,
        WebhookEventType::ORDER_RETURN_STATUS_CHANGED,
    ];

    /** @param iterable<OrderListener> $listeners */
    public function __construct(
        private EntityManagerInterface $em,
        private Deliveries $deliveries,
        #[AutowireIterator(OrderListener::class)]
        private iterable $listeners,
    ) {
    }

    public function followed(): bool
    {
        foreach ($this->listeners as $listener) {
            return true;
        }

        return false;
    }

    /** @param array<string, ?string> $headers */
    public function receive(SellerApiClient $client, string $secret, string $body, array $headers): WebhookResult
    {
        return (new WebhookReceiver($secret, $this->deliveries))
            ->receive($body, $headers, fn (PurchaseCreated|PurchaseRevoked|FulfillmentStatusChanged|ReturnStatusChanged $event) => $this->tell($client, $event));
    }

    // ACMS-OTO-0017
    public function missed(SellerApiClient $client, \DateTimeImmutable $since): void
    {
        $feed = new IdentityApi($client);
        $cursor = null;
        do {
            $page = $feed->webhookGetEvents($since, $cursor, self::TYPES);
            foreach ($page->content as $sent) {
                $event = WebhookReceiver::EVENTS[$sent->type] ?? null;
                if (null !== $event) {
                    $this->once($sent->id, fn () => $this->tell($client, $event::fromWebhook($sent->id, $sent->data)));
                }
            }
            $cursor = $page->nextCursor;
        } while (null !== $cursor);
    }

    // ACMS-OTO-0015, ACMS-OTO-0017
    public function placed(SellerApiClient $client, \DateTimeImmutable $since): void
    {
        $orders = new OrderApi($client);
        $number = 0;
        do {
            $further = $this->deliveries->alone(function () use ($client, $orders, $since, $number): bool {
                $page = $orders->fulfillmentList($client->config->organizationId, $since, page: $number);
                foreach ($page->content as $fulfillment) {
                    $this->changed($fulfillment);
                }

                return $page->hasNext;
            });
            ++$number;
        } while ($further);
    }

    // ACMS-OTO-0015
    public function follow(SellerApiClient $client, string $id): ?FulfillmentResponseDto
    {
        return $this->deliveries->alone(fn (): ?FulfillmentResponseDto => $this->read($client, $id));
    }

    private function once(string $id, \Closure $tell): void
    {
        $this->deliveries->alone(function () use ($id, $tell): void {
            if (!$this->deliveries->processed($id)) {
                $tell();
                $this->deliveries->markProcessed($id);
            }
        });
    }

    private function bought(string $purchaseId): ?string
    {
        foreach ($this->listeners as $listener) {
            $id = $listener->fulfillment($purchaseId);
            if (null !== $id) {
                return $id;
            }
        }

        return null;
    }

    private function tell(SellerApiClient $client, PurchaseCreated|PurchaseRevoked|FulfillmentStatusChanged|ReturnStatusChanged $event): void
    {
        $id = $event instanceof PurchaseRevoked ? $this->bought($event->purchaseId) : $event->fulfillmentId;
        if (null !== $id) {
            $this->read($client, $id);
        }
    }

    private function read(SellerApiClient $client, string $id): ?FulfillmentResponseDto
    {
        try {
            $fulfillment = (new OrderApi($client))->fulfillmentGetById($id);
        } catch (ApiException $failure) {
            if (Response::HTTP_NOT_FOUND === $failure->status()) {
                return null;
            }
            throw $failure;
        }
        if (!\in_array($client->config->organizationId, [null, $fulfillment->organizationId], true)) {
            return null;
        }
        $this->changed($fulfillment);

        return $fulfillment;
    }

    private function changed(FulfillmentResponseDto $fulfillment): void
    {
        foreach ($this->listeners as $listener) {
            $listener->changed($fulfillment);
        }
        if (array_any($fulfillment->items, fn (FulfillmentItemDto $line): bool => null !== $this->bought($line->id))) {
            $this->keep($fulfillment);
        }
    }

    // ACMS-OTO-0021
    private function keep(FulfillmentResponseDto $fulfillment): void
    {
        $kept = $this->em->find(Fulfillment::class, $fulfillment->id);
        if (null === $kept) {
            $this->em->persist($kept = new Fulfillment($fulfillment->id));
        }
        $kept->follow($fulfillment);
        $this->em->flush();
    }
}
