<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Http;

use Symfony\Component\HttpClient\Response\StreamableInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

// ACMS-CORE-1403
final readonly class ConcurrentResponse implements ResponseInterface, StreamableInterface
{
    public function __construct(
        private ConcurrentClient $client,
        public ResponseInterface&StreamableInterface $response,
    ) {
    }

    public function getStatusCode(): int
    {
        return $this->ended()->getStatusCode();
    }

    public function getHeaders(bool $throw = true): array
    {
        return $this->ended()->getHeaders($throw);
    }

    public function getContent(bool $throw = true): string
    {
        return $this->ended()->getContent($throw);
    }

    /** @return array<mixed> */
    public function toArray(bool $throw = true): array
    {
        return $this->ended()->toArray($throw);
    }

    public function toStream(bool $throw = true)
    {
        return $this->ended()->toStream($throw);
    }

    public function cancel(): void
    {
        $this->response->cancel();
    }

    public function getInfo(?string $type = null): mixed
    {
        return $this->response->getInfo($type);
    }

    private function ended(): ResponseInterface&StreamableInterface
    {
        $this->client->await($this->response);

        return $this->response;
    }
}
