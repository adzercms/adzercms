<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use AdzerCMS\Support\Entity\Ticket;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class TicketKinds
{
    /** @param iterable<TicketKindSource> $sources */
    public function __construct(#[AutowireIterator(TicketKindSource::class)] private iterable $sources)
    {
    }

    /** @return list<TicketKind> */
    public function all(): array
    {
        $kinds = [];
        foreach ($this->sources as $source) {
            $kinds = [...$kinds, ...$source->kinds()];
        }

        return $kinds;
    }

    #[AsTwigFunction('ticket_kind')]
    public function of(Ticket $ticket): ?TicketKind
    {
        return array_find($this->all(), static fn (TicketKind $kind): bool => $kind->value === $ticket->getKind());
    }

    #[AsTwigFunction('ticket_subject')]
    public function titled(Ticket $ticket): TranslatableInterface
    {
        return t('support.ticket.titled', ['kind' => $this->of($ticket)?->label() ?? 'none', 'subject' => $ticket->getSubject()]);
    }
}
