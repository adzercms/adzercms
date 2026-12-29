<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui\Fixture;

use AdzerCMS\Contracts\Ui\Landing;
use Symfony\Contracts\Translation\TranslatableInterface;

final class Threshold implements Landing
{
    public bool $leads = false;

    /** @var array{route: string, params: array<string, string|int>}|null */
    public ?array $place = null;

    public function leads(): bool
    {
        return $this->leads;
    }

    public function landing(int $subject): ?array
    {
        return $this->place;
    }

    public function group(int $subject): ?TranslatableInterface
    {
        return null;
    }
}
