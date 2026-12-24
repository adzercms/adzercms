<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Moderation;

use AdzerCMS\Core\Ui\Stored;

interface Moderated
{
    public function getDecision(): Decision;

    public function getReason(): ?string;

    public function submission(): Stored;

    public function decide(Decision $decision, ?string $reason = null): void;

    public function decisionNotice(): DecisionNotice;
}
