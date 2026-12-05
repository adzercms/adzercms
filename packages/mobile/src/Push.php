<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use AdzerCMS\Mobile\Repository\TokenRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Clock\now;

#[AsEventListener(event: KernelEvents::TERMINATE, method: 'release')]
#[AsEventListener(event: ConsoleEvents::TERMINATE, method: 'release')]
final class Push implements ResetInterface
{
    public const RIPE = '-15 minutes';
    public const KEPT = '-1 day';

    private readonly ?PushDelivery $module;

    /** @var list<Message> */
    private array $messages = [];

    /** @param iterable<PushDelivery> $modules */
    public function __construct(
        #[AutowireIterator(PushDelivery::class)] iterable $modules,
        private readonly TokenRepository $tokens,
        private readonly LoggerInterface $logger,
    ) {
        $this->module = [...$modules][0] ?? null;
    }

    public function delivery(): ?PushDelivery
    {
        return true === $this->module?->ready() ? $this->module : null;
    }

    /** @param array<string, scalar> $data */
    public function send(string $title, string $body = '', array $data = []): void
    {
        $this->messages[] = new Message($title, $body, $data);
    }

    public function release(): void
    {
        $messages = $this->messages;
        $this->messages = [];
        $delivery = [] === $messages ? null : $this->delivery();
        if (null === $delivery) {
            return;
        }

        foreach ($messages as $message) {
            $after = 0;
            while ([] !== $page = $this->tokens->page($after, $delivery->portion())) {
                $after = (int) array_key_last($page);
                try {
                    $tickets = $delivery->send(array_values($page), $message);
                } catch (PushFailed $failure) {
                    $this->logger->error('Push delivery failed: {reason}', ['reason' => $failure->getMessage()]);
                    continue;
                }
                $ids = array_flip($page);
                $this->tokens->sent(array_combine(array_map(static fn (string $token): int => $ids[$token], array_keys($tickets->receipts)), $tickets->receipts), now());
                $this->tokens->drop(array_map(static fn (string $token): int => $ids[$token], $tickets->gone));
            }
        }
    }

    /** @return array{dropped: int, cleared: int, failure: ?string} */
    public function receipts(): array
    {
        $dropped = $cleared = [];
        $failure = null;
        $delivery = $this->delivery();
        if (null === $delivery) {
            return ['dropped' => 0, 'cleared' => 0, 'failure' => null];
        }

        $kept = now()->modify(self::KEPT);
        foreach (array_chunk($this->tokens->ripe(now()->modify(self::RIPE)), $delivery->portion(), true) as $page) {
            try {
                $answers = $delivery->receipts(array_column($page, 'receipt'));
            } catch (PushFailed $failed) {
                $failure = $failed->getMessage();
                break;
            }
            foreach ($page as $id => ['receipt' => $receipt, 'sent' => $sent]) {
                if (true === ($answers[$receipt] ?? null)) {
                    $dropped[] = $id;
                } elseif (isset($answers[$receipt]) || $sent < $kept) {
                    $cleared[] = $id;
                }
            }
        }

        $this->tokens->drop($dropped);
        $this->tokens->clear($cleared);

        return ['dropped' => \count($dropped), 'cleared' => \count($cleared), 'failure' => $failure];
    }

    public function reset(): void
    {
        $this->messages = [];
    }
}
