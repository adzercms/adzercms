<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests\Fixture;

use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\PushDelivery;
use AdzerCMS\Mobile\PushFailed;
use AdzerCMS\Mobile\Receipts;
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

    /** @var array<string, string> */
    public array $refused = [];

    public Receipts $answers;

    /** @var list<array{list<string>, Message}> */
    public array $sent = [];

    /** @var list<list<string>> */
    public array $asked = [];

    public function __construct()
    {
        $this->answers = new Receipts();
    }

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
        $refused = array_intersect_key($this->refused, array_flip($tokens));
        $kept = array_values(array_diff($tokens, $this->gone, array_keys($refused)));

        return new Tickets(array_combine($kept, array_map(static fn (string $token): string => self::RECEIPT.$token, $kept)), array_values(array_intersect($tokens, $this->gone)), $refused);
    }

    public function receipts(array $receipts): Receipts
    {
        $this->asked[] = $receipts;
        if ($this->silent) {
            throw new PushFailed('the courier is silent');
        }

        return $this->answers;
    }
}
