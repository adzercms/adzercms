<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Push
{
    private ?PushDelivery $module;

    /** @param iterable<PushDelivery> $modules */
    public function __construct(#[AutowireIterator(PushDelivery::class)] iterable $modules)
    {
        $this->module = [...$modules][0] ?? null;
    }

    public function delivery(): ?PushDelivery
    {
        return true === $this->module?->ready() ? $this->module : null;
    }
}
