<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Tests\Fixture;

use AdzerCMS\Support\TicketKind;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

enum KindFixture: string implements TicketKind
{
    case Repair = 'fixture.repair';
    case Return = 'fixture.return';

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage($this->name);
    }

    public function badge(): string
    {
        return 'info';
    }
}
