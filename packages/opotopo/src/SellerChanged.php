<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Core\Setting\SettingSaved;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

// ACMS-OTO-0012
#[AsEventListener]
final readonly class SellerChanged
{
    private const SETTINGS = [OpotopoSettings::KEY, OpotopoSettings::ORGANIZATION, OpotopoSettings::PUBLISH];

    public function __construct(private ItemRegistry $items)
    {
    }

    public function __invoke(SettingSaved $saved): void
    {
        if (\in_array($saved->name, self::SETTINGS, true)) {
            $this->items->resend();
        }
    }
}
