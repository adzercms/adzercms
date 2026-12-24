<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Opotopo\OpotopoBundle;

// ACMS-OTO-0018
final readonly class EventState implements Fragment
{
    public function __construct(private Connection $connection)
    {
    }

    public function place(): string
    {
        return self::ADMIN_SETTINGS_MODULE.Registry::lowerKey(OpotopoBundle::class);
    }

    public function fragment(?int $subject): ?array
    {
        $failure = $this->connection->failure();

        return null === $failure ? null : ['template' => '@Opotopo/_events.html.twig', 'context' => ['refusal' => new Refusal($failure)]];
    }
}
