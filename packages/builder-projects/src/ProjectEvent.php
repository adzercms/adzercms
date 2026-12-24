<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects;

use AdzerCMS\Contracts\Notice\Event;

enum ProjectEvent: string implements Event
{
    case Offer = 'builderprojects.event.offer';
    case Outcome = 'builderprojects.event.outcome';
    case Decision = 'builderprojects.event.decision';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::Offer => '@BuilderProjects/notice/offer',
            self::Outcome => '@BuilderProjects/notice/outcome',
            self::Decision => '@BuilderProjects/notice/decision',
        };
    }

    public function awaited(): bool
    {
        return false;
    }
}
