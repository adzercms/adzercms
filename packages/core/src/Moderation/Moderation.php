<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Moderation;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Ui\GuardedSave;
use Psr\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\Translation\t;

final readonly class Moderation
{
    public const DECISION = 'decision';
    public const REASON = 'reason';

    public function __construct(
        private GuardedSave $saves,
        private Notifier $notifier,
        private EventDispatcherInterface $events,
    ) {
    }

    public function decide(Moderated $subject, ?Decision $decision, string $reason): ?Refusal
    {
        $refusal = $this->saves->record($subject, $subject->submission(...), fn (): ?Refusal => $this->settle($subject, $decision, $reason));
        if (null !== $refusal) {
            return $refusal;
        }

        $notice = $subject->decisionNotice();
        $this->notifier->notify($notice->author, $notice->event, $notice->context + ['reason' => $subject->getReason()],
            implode("\0", [$notice->item, $subject->getDecision()->value, (string) $subject->getReason()]));

        return null;
    }

    private function settle(Moderated $subject, ?Decision $decision, string $reason): ?Refusal
    {
        if (null === $decision || !\in_array($decision, $subject->decisions(), true)) {
            return new Refusal(t('core.moderation.refusal.decision'));
        }

        $reason = trim($reason);
        if (Decision::Published !== $decision && '' === $reason) {
            return new Refusal(t('core.moderation.refusal.reason'));
        }

        $subject->decide($decision, Decision::Published === $decision ? null : $reason);
        $this->events->dispatch(new Decided($subject));

        return null;
    }
}
