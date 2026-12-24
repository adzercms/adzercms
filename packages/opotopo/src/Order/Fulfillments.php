<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Opotopo\Entity\Fulfillment;
use AdzerCMS\Opotopo\SellerClient;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Api\LogisticsApi;
use Opotopo\SellerApi\Api\Model\CancelFulfillmentRequestDto;
use Opotopo\SellerApi\Api\Model\CarrierPointResponseDto;
use Opotopo\SellerApi\Api\Model\DispatchFulfillmentRequestDto;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Opotopo\SellerApi\Api\Model\HandOverFulfillmentRequestDto;
use Opotopo\SellerApi\Api\OrderApi;
use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\Problem;
use Opotopo\SellerApi\SellerApiClient;
use Psr\Http\Client\ClientExceptionInterface;

use function Symfony\Component\Translation\t;

// ACMS-OTO-0022
final readonly class Fulfillments
{
    private const TEMPLATE = '@Opotopo/_fulfillment.html.twig';

    public function __construct(private EntityManagerInterface $em, private SellerClient $seller, private Events $events)
    {
    }

    /** @return array{template: string, context: array<string, mixed>}|null */
    public function fragment(string $id): ?array
    {
        $fulfillment = $this->em->find(Fulfillment::class, $id);

        return null === $fulfillment ? null : ['template' => self::TEMPLATE, 'context' => ['fulfillment' => $fulfillment]];
    }

    public function read(Fulfillment $fulfillment): FulfillmentResponseDto|Refusal
    {
        return $this->ask(fn (SellerApiClient $client): ?FulfillmentResponseDto => $this->events->follow($client, $fulfillment->getId()))
            ?? new Refusal(t('opotopo.fulfillment.missing'));
    }

    /** @return list<CarrierPointResponseDto>|Refusal */
    public function points(Fulfillment $fulfillment): array|Refusal
    {
        return $this->ask(static fn (SellerApiClient $client): array => (new OrderApi($client))->fulfillmentDropOffPoints($fulfillment->getId()));
    }

    public function dispatch(Fulfillment $fulfillment, DispatchFulfillmentRequestDto $request): ?Refusal
    {
        return $this->act($fulfillment, static fn (OrderApi $orders) => $orders->fulfillmentDispatch($fulfillment->getId(), $request));
    }

    public function handOver(Fulfillment $fulfillment, string $code): ?Refusal
    {
        return $this->act($fulfillment, static fn (OrderApi $orders) => $orders->fulfillmentHandOver($fulfillment->getId(), new HandOverFulfillmentRequestDto(['pickupCode' => $code])));
    }

    public function cancel(Fulfillment $fulfillment, string $reason): ?Refusal
    {
        return $this->act($fulfillment, static fn (OrderApi $orders) => $orders->fulfillmentCancel($fulfillment->getId(), new CancelFulfillmentRequestDto(['reason' => $reason])));
    }

    public function document(string $shipmentId, string $type): string|Refusal
    {
        return $this->ask(static fn (SellerApiClient $client): string => (string) (new LogisticsApi($client))->document($shipmentId, $type));
    }

    // ACMS-OTO-0023
    private function act(Fulfillment $fulfillment, \Closure $step): ?Refusal
    {
        $refusal = $this->ask(static function (SellerApiClient $client) use ($step): null {
            $step(new OrderApi($client));

            return null;
        });
        if (null === $refusal) {
            $this->read($fulfillment);
        }

        return $refusal;
    }

    /**
     * @template T
     *
     * @param \Closure(SellerApiClient): T $question
     *
     * @return T|Refusal
     */
    private function ask(\Closure $question): mixed
    {
        $client = $this->seller->open();
        if (null === $client) {
            return new Refusal(t('opotopo.fulfillment.keyless'));
        }

        try {
            return $question($client);
        } catch (ApiException|ClientExceptionInterface $failure) {
            return new Refusal(t('opotopo.fulfillment.refused', ['reason' => Problem::message($failure)]));
        }
    }
}
