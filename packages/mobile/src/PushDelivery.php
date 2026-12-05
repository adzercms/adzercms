<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use AdzerCMS\Contracts\Setting\Owner;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PushDelivery extends Owner
{
    public function ready(): bool;

    public function accepts(string $token): bool;

    /** @return positive-int */
    public function portion(): int;

    /**
     * @param non-empty-list<string> $tokens
     *
     * @throws PushFailed
     */
    public function send(array $tokens, Message $message): Tickets;

    /**
     * @param non-empty-list<string> $receipts
     *
     * @return array<string, bool>
     *
     * @throws PushFailed
     */
    public function receipts(array $receipts): array;
}
