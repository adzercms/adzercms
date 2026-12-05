<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests\Fixture;

use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\PushDelivery;
use AdzerCMS\Mobile\PushFailed;
use AdzerCMS\Mobile\Tickets;

final class Courier implements PushDelivery
{
    public const PREFIX = 'courier:';
    public const RECEIPT = 'receipt:';

    public bool $ready = true;

    /** @var positive-int */
    public int $portion = 100;

    /** @var list<string> */
    public array $down = [];

    public bool $silent = false;

    /** @var list<string> */
    public array $gone = [];

    /** @var array<string, bool> */
    public array $answers = [];

    /** @var list<array{list<string>, Message}> */
    public array $sent = [];

    /** @var list<list<string>> */
    public array $asked = [];

    public function settingFields(): array
    {
        return [];
    }

    public function ready(): bool
    {
        return $this->ready;
    }

    public function accepts(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }

    public function portion(): int
    {
        return $this->portion;
    }

    public function send(array $tokens, Message $message): Tickets
    {
        $this->sent[] = [$tokens, $message];
        if ([] !== array_intersect($tokens, $this->down)) {
            throw new PushFailed('the courier is down');
        }
        $kept = array_values(array_diff($tokens, $this->gone));

        return new Tickets(array_combine($kept, array_map(static fn (string $token): string => self::RECEIPT.$token, $kept)), array_values(array_intersect($tokens, $this->gone)));
    }

    public function receipts(array $receipts): array
    {
        $this->asked[] = $receipts;
        if ($this->silent) {
            throw new PushFailed('the courier is silent');
        }

        return array_intersect_key($this->answers, array_flip($receipts));
    }
}
