<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests;

use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Opotopo\OpotopoSettings;
use Opotopo\SellerApi\Api\BookmarkApi;
use Opotopo\SellerApi\Api\IdentityApi;
use Opotopo\SellerApi\Api\OrderApi;
use StandardWebhooks\Webhook;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

trait Marketplace
{
    use Configuration;

    private const STORAGE = 'https://storage.opotopo.example.test/';
    private const KEY = 'seller-key';
    private const ORGANIZATION = '0199a000-0000-7000-8000-00000000a001';
    private const SYNC = OpotopoSettings::API.'/rest/v1/advertisement/seller/ads/sync';
    private const CATEGORIES = self::SYNC.'/categories';
    private const MAPPED = '0199a000-0000-7000-8000-00000000c0ff';
    private const AD = OpotopoSettings::API.'/rest/v1/advertisement/seller/ads/';
    private const INITIATE = OpotopoSettings::API.'/rest/v1/file/seller/upload/initiate';
    private const COMPLETE = OpotopoSettings::API.'/rest/v1/file/seller/upload/complete';
    private const MOVE = OpotopoSettings::API.BookmarkApi::COLLECTION_MOVE_ITEMS;
    private const WEBHOOKS = OpotopoSettings::API.IdentityApi::WEBHOOK_GET_WEBHOOKS;
    private const EVENTS = OpotopoSettings::API.IdentityApi::WEBHOOK_GET_EVENTS;
    private const EVENTS_PAGE = 2;
    private const FULFILLMENTS = OpotopoSettings::API.OrderApi::FULFILLMENT_LIST;
    private const SHIPMENTS = OpotopoSettings::API.'/rest/v1/logistics/seller/shipments/';
    private const ORDER = '0199a000-0000-7000-8000-00000000e001';
    private const PURCHASE = '0199a000-0000-7000-8000-00000000b001';
    protected const CREATED = 'order.purchase.created';
    protected const REVOKED = 'order.purchase.revoked';
    protected const STATUS = 'order.fulfillment.status.changed';
    protected const RETURNED = 'order.return.status.changed';

    /** @var list<array{key: string, body: array<string, mixed>}> */
    private array $synced = [];

    /** @var list<string> */
    private array $archived = [];

    /** @var list<array{request: array<string, mixed>, type: string, content: string}> */
    private array $uploads = [];

    /** @var list<array{key: string, collectionId: ?string, advertisementIds: list<string>}> */
    private array $moved = [];

    /** @var array<string, string> */
    private array $ads = [];

    /** @var array<string, array{error: string, errorDetails: array<string, string>, errorText?: string}> */
    private array $refusals = [];

    /** @var array<string, array<string, mixed>> */
    private array $remarks = [];

    /** @var array<string, array<string, mixed>> */
    private array $gitSources = [];

    /** @var array<string, array{id: string, url: string, events: list<string>, disabled: bool}> */
    private array $webhooks = [];

    /** @var list<array{id: string, type: string, timestamp: string, data: array<string, mixed>}> */
    private array $events = [];

    /** @var array<string, array<string, mixed>> */
    private array $fulfillments = [];

    /** @var list<array{id: string, action: string, body: array<string, mixed>, language: string}> */
    private array $acts = [];

    /** @var array<string, string> */
    private array $actRefusals = [];

    /** @var list<array<string, string>> */
    private array $points = [];

    /** @var array<string, string> */
    private array $documents = [];

    /** @var list<string> */
    private array $denied = [];

    private bool $down = false;

    private int $sequence = 0;

    private function connect(): void
    {
        $this->configure([
            OpotopoSettings::KEY => self::KEY,
            OpotopoSettings::ORGANIZATION => self::ORGANIZATION,
            OpotopoSettings::PUBLISH => '1',
        ]);
        self::service(HttpAnswers::class)->respond($this->platform(...));
    }

    private function keep(): void
    {
        $job = self::command('adzercms:opotopo-events');
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>       $details
     */
    private function place(string $id, string $status, array $items = [], array $details = []): void
    {
        $this->fulfillments[$id] = $details + [
            'id' => $id, 'orderId' => self::ORDER, 'organizationId' => self::ORGANIZATION, 'method' => 'COURIER', 'status' => $status,
            'createdAt' => gmdate(\DATE_ATOM, time() + 1), 'items' => $items, 'availableActions' => [], 'trackingRequired' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function purchase(string $fulfillment): array
    {
        return [
            'purchaseId' => self::PURCHASE, 'orderId' => self::ORDER, 'fulfillmentId' => $fulfillment,
            'advertisementId' => '0199a000-0000-7000-8000-00000000d001', 'quantity' => 1, 'amount' => 1500, 'delivery' => 'GOODS', 'purchasedAt' => '2026-12-24T10:00:00Z',
        ];
    }

    /** @return array<string, mixed> */
    private static function transition(string $fulfillment, string $status): array
    {
        return ['fulfillmentId' => $fulfillment, 'orderId' => self::ORDER, 'status' => $status, 'changedAt' => '2026-12-24T10:00:00Z'];
    }

    /** @return array<string, mixed> */
    private static function claim(string $fulfillment): array
    {
        return ['returnId' => '0199a000-0000-7000-8000-00000000c001', 'fulfillmentId' => $fulfillment, 'orderId' => self::ORDER, 'kind' => 'RETURN', 'status' => 'ACCEPTED', 'changedAt' => '2026-12-24T10:00:00Z'];
    }

    /** @return array<string, mixed> */
    private static function revocation(string $purchase = self::PURCHASE): array
    {
        return ['purchaseId' => $purchase, 'orderId' => self::ORDER, 'advertisementId' => '0199a000-0000-7000-8000-00000000d001', 'revokedAt' => '2026-12-24T10:00:00Z'];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private static function items(array $body): array
    {
        $items = $body['items'] ?? null;

        return \is_array($items) && array_is_list($items) ? $items : self::fail('the sync carries no items');
    }

    /** @param array<string, mixed> $options */
    private function platform(string $method, string $url, array $options): MockResponse
    {
        $body = \is_string($options['body'] ?? null) ? $options['body'] : '';

        return match (true) {
            $this->down => new JsonMockResponse(['title' => 'SERVICE_UNAVAILABLE', 'status' => 503], ['http_code' => 503]),
            array_any($this->denied, static fn (string $address): bool => str_starts_with($url, $address)) => new JsonMockResponse(['title' => 'ACCESS_DENIED', 'status' => 403], ['http_code' => 403]),
            str_starts_with($url, self::WEBHOOKS) => $this->webhook($method, substr($url, \strlen(self::WEBHOOKS)), (array) json_decode($body, true)),
            str_starts_with($url, self::EVENTS) => $this->feed(self::query($url)),
            str_starts_with($url, self::SHIPMENTS) => $this->document(substr($url, \strlen(self::SHIPMENTS))),
            'POST' === $method && str_starts_with($url, self::FULFILLMENTS) => $this->act(substr($url, \strlen(self::FULFILLMENTS) + 1), $options, (array) json_decode($body, true)),
            str_ends_with($url, '/drop-off-points') => new JsonMockResponse($this->points),
            str_starts_with($url, self::FULFILLMENTS) => $this->fulfillment(substr((string) strtok($url, '?'), \strlen(self::FULFILLMENTS) + 1), self::query($url)),
            self::SYNC === $url => $this->sync($options, (array) json_decode($body, true)),
            self::CATEGORIES === $url => self::categorize((array) json_decode($body, true)),
            self::INITIATE === $url => $this->initiate((array) json_decode($body, true)),
            self::COMPLETE === $url => new JsonMockResponse(['uuid' => ((array) json_decode($body, true))['fileId'] ?? null]),
            'PUT' === $method && self::MOVE === $url => $this->move($options, (array) json_decode($body, true)),
            'DELETE' === $method && str_starts_with($url, self::AD) => $this->archive(substr($url, \strlen(self::AD))),
            'PUT' === $method && str_starts_with($url, self::STORAGE) => $this->store($options, $body),
            default => self::fail(\sprintf('unexpected request %s %s', $method, $url)),
        };
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $body
     */
    private function sync(array $options, array $body): MockResponse
    {
        $this->synced[] = ['key' => self::header($options, 'x-api-key'), 'body' => $body];
        $results = [];
        foreach (self::items($body) as $item) {
            $sku = \is_string($item['sku'] ?? null) ? $item['sku'] : self::fail('an item without sku');
            $created = !isset($this->ads[$sku]);
            $this->ads[$sku] ??= $this->id();
            $this->archived = array_values(array_diff($this->archived, [$this->ads[$sku]]));
            $results[] = ['sku' => $sku, 'advertisementId' => $this->ads[$sku], 'created' => $created] + ($this->refusals[$sku] ?? $this->remarks[$sku] ?? [])
                + (isset($item['packageGitSource'], $this->gitSources[$sku]) ? ['packageGitSource' => $this->gitSources[$sku]] : []);
        }

        return new JsonMockResponse(['accepted' => \count($results), 'created' => 0, 'updated' => 0, 'failed' => 0, 'results' => $results]);
    }

    /** @param array<string, mixed> $body */
    private static function categorize(array $body): MockResponse
    {
        return new JsonMockResponse(['results' => array_map(static fn (mixed $item): array => ['categoryId' => \is_array($item) ? $item['categoryId'] ?? (isset($item['shopCategoryPath']) ? self::MAPPED : null) : null], self::items($body))]);
    }

    /** @param array<string, mixed> $request */
    private function initiate(array $request): MockResponse
    {
        $fileId = $this->id();
        $this->uploads[] = ['request' => $request + ['fileId' => $fileId], 'type' => '', 'content' => ''];

        return new JsonMockResponse(['fileId' => $fileId, 'objectKey' => 'uploads/'.$fileId, 'requiredHeaders' => [], 'singleUrl' => self::STORAGE.'single/'.$fileId, 'partSize' => 0]);
    }

    /** @param array<string, mixed> $options */
    private function store(array $options, string $content): MockResponse
    {
        $last = array_key_last($this->uploads) ?? self::fail('content before the upload is initiated');
        $this->uploads[$last] = ['request' => $this->uploads[$last]['request'], 'type' => self::header($options, 'content-type'), 'content' => $content];

        return new MockResponse('');
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $body
     */
    private function move(array $options, array $body): MockResponse
    {
        $ids = $body['advertisementIds'] ?? null;
        $collection = $body['collectionId'] ?? null;
        $this->moved[] = [
            'key' => self::header($options, 'x-api-key'),
            'collectionId' => \is_string($collection) ? $collection : null,
            'advertisementIds' => \is_array($ids) ? array_values(array_map(strval(...), $ids)) : self::fail('the move carries no advertisements'),
        ];

        return new MockResponse('', ['http_code' => 204]);
    }

    /** @param array<string, mixed> $data */
    private function deliver(string $id, string $type, array $data, ?string $secret = null): int
    {
        $sent = time();
        $body = json_encode(['type' => $type, 'timestamp' => gmdate(\DATE_ATOM, $sent), 'data' => $data], \JSON_THROW_ON_ERROR);
        $this->client->request('POST', '/webhook/opotopo', server: [
            'HTTP_WEBHOOK_ID' => $id,
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $sent,
            'HTTP_WEBHOOK_SIGNATURE' => (new Webhook($secret ?? self::signature((string) array_key_last($this->webhooks))))->sign($id, $sent, $body),
        ], content: $body);

        return $this->client->getResponse()->getStatusCode();
    }

    /** @param array<string, mixed> $body */
    private function webhook(string $method, string $path, array $body): MockResponse
    {
        $id = strtok($path, '/');
        if ('POST' === $method) {
            $url = $body['url'] ?? null;
            $events = $body['events'] ?? null;
            $id = 'ep_'.$this->id();
            $this->webhooks[$id] = [
                'id' => $id,
                'url' => \is_string($url) ? $url : self::fail('a webhook without an address'),
                'events' => \is_array($events) ? array_values(array_map(strval(...), $events)) : self::fail('a webhook without events'),
                'disabled' => false,
            ];

            return new JsonMockResponse($this->webhooks[$id]);
        }
        if (false === $id) {
            return new JsonMockResponse(array_values($this->webhooks));
        }
        if ('DELETE' === $method) {
            unset($this->webhooks[$id]);

            return new MockResponse('', ['http_code' => 204]);
        }

        return new JsonMockResponse(['secret' => self::signature($id)]);
    }

    private static function signature(string $endpoint): string
    {
        return 'whsec_'.base64_encode($endpoint);
    }

    /** @param array<array-key, string> $query */
    private function feed(array $query): MockResponse
    {
        $since = new \DateTimeImmutable($query['since'] ?? '@0');
        $kept = array_values(array_filter($this->events, static fn (array $event): bool => new \DateTimeImmutable($event['timestamp']) >= $since && $event['id'] > ($query['cursor'] ?? '')));
        $page = \array_slice($kept, 0, self::EVENTS_PAGE);

        return new JsonMockResponse(['content' => $page, 'nextCursor' => \count($kept) > self::EVENTS_PAGE ? $page[self::EVENTS_PAGE - 1]['id'] : null]);
    }

    /** @param array<array-key, string> $query */
    private function fulfillment(string $id, array $query): MockResponse
    {
        if ('' !== $id) {
            return isset($this->fulfillments[$id])
                ? new JsonMockResponse($this->fulfillments[$id])
                : new JsonMockResponse(['title' => 'NOT_FOUND', 'status' => 404], ['http_code' => 404]);
        }
        $from = new \DateTimeImmutable($query['from'] ?? '@0');
        $placed = array_values(array_filter($this->fulfillments, static fn (array $fulfillment): bool => \is_string($fulfillment['createdAt'] ?? null) && new \DateTimeImmutable($fulfillment['createdAt']) >= $from));

        return new JsonMockResponse(['content' => \array_slice($placed, (int) ($query['page'] ?? 0), 1), 'hasNext' => \count($placed) > (int) ($query['page'] ?? 0) + 1]);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $body
     */
    private function act(string $path, array $options, array $body): MockResponse
    {
        [$id, $action] = explode('/', $path);
        $this->acts[] = ['id' => $id, 'action' => $action, 'body' => $body, 'language' => self::header($options, 'accept-language')];
        if (isset($this->actRefusals[$action])) {
            return new JsonMockResponse(['title' => 'REFUSED', 'detail' => $this->actRefusals[$action], 'status' => 422], ['http_code' => 422]);
        }
        $this->fulfillments[$id] = match ($action) {
            'dispatch' => ['status' => 'SELLER_PICKUP' === $this->fulfillments[$id]['method'] ? 'READY_FOR_PICKUP' : 'SHIPPED'] + array_intersect_key($body, ['carrierName' => 0, 'trackingNumber' => 0]),
            'hand-over' => ['status' => 'RECEIVED', 'availableActions' => []],
            default => ['availableActions' => []],
        } + $this->fulfillments[$id];

        return new JsonMockResponse($this->fulfillments[$id]);
    }

    private function document(string $path): MockResponse
    {
        return isset($this->documents[$path])
            ? new MockResponse($this->documents[$path], ['response_headers' => ['content-type' => 'application/pdf']])
            : new JsonMockResponse(['title' => 'DELIVERY_DOCUMENT_MISSING', 'detail' => 'The carrier has not prepared the document yet', 'status' => 422], ['http_code' => 422]);
    }

    /** @return array<array-key, string> */
    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return array_filter($query, \is_string(...));
    }

    private function archive(string $advertisementId): MockResponse
    {
        $this->archived[] = $advertisementId;

        return new MockResponse('', ['http_code' => 204]);
    }

    /** @param array<string, mixed> $options */
    private static function header(array $options, string $name): string
    {
        $lines = $options['normalized_headers'][$name] ?? [];
        $line = \is_array($lines) && \is_string($lines[0] ?? null) ? $lines[0] : '';

        return trim(substr($line, (int) strpos($line, ':') + 1));
    }

    private function id(): string
    {
        return \sprintf('0199a000-0000-7000-8000-%012d', ++$this->sequence);
    }
}
