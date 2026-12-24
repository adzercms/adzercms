<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Moderation;

use AdzerCMS\Core\Ui\Stored;

interface Moderated
{
    public function getDecision(): Decision;

    /** @return list<Decision> */
    public function decisions(): array;

    public function getReason(): ?string;

    public function submission(): Stored;

    public function decide(Decision $decision, ?string $reason = null): void;

    public function decisionNotice(): DecisionNotice;
}
