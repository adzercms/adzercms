<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui\Fixture;

use AdzerCMS\Contracts\Ui\Landing;

final class Threshold implements Landing
{
    public bool $leads = false;
    public int $asked = 0;

    /** @var array{route: string, params: array<string, string|int>}|null */
    public ?array $place = null;

    public function leads(): bool
    {
        ++$this->asked;

        return $this->leads;
    }

    public function landing(int $subject): ?array
    {
        return $this->place;
    }
}
