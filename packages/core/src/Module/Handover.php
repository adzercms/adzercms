<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

interface Handover
{
    public const SCRIPT = __DIR__.'/../../bin/adzercms-compose';

    public function hand(Composition $composition, int $operation): void;

    public function report(int $operation, ?string $refusal): void;
}
