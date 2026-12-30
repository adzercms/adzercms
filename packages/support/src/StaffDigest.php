<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Repository\TicketRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class StaffDigest
{
    public const SHOWN = 20;

    private const HOUR = 3600;

    /** @param iterable<DigestSection> $sections */
    public function __construct(
        private TicketRepository $tickets,
        private SupportSettings $support,
        private TicketKinds $kinds,
        private UrlGeneratorInterface $urls,
        #[AutowireIterator(DigestSection::class)]
        private iterable $sections,
    ) {
    }

    /** @return array{summary: list<TranslatableInterface>, lines: list<DigestLine>} */
    public function collect(?\DateTimeImmutable $moment = null): array
    {
        $now = $moment ?? now();
        $deadline = $now->modify(sprintf('-%d hours', $this->support->overdueHours()));
        $tickets = $this->tickets->awaitingStaff();
        $summary = [];
        $lines = [];

        if ([] !== $tickets) {
            $summary[] = t('support.digest.tickets', ['count' => \count($tickets)]);
            $lines = self::shown(array_map(
                fn (Ticket $ticket): DigestLine => new DigestLine(
                    $this->waiting($ticket, $now, $deadline),
                    $this->urls->generate('support_ticket', ['id' => $ticket->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
                ),
                $tickets,
            ));
        }

        foreach ($this->sections as $section) {
            $found = $section->lines();
            if ([] !== $found) {
                $summary[] = $section->summary(\count($found));
                $lines = [...$lines, ...self::shown($found)];
            }
        }

        return ['summary' => $summary, 'lines' => $lines];
    }

    /**
     * @param list<DigestLine> $lines
     *
     * @return list<DigestLine>
     */
    private static function shown(array $lines): array
    {
        $rest = \count($lines) - self::SHOWN;

        return $rest > 0 ? [...\array_slice($lines, 0, self::SHOWN), new DigestLine(t('support.digest.more', ['count' => $rest]))] : $lines;
    }

    private function waiting(Ticket $ticket, \DateTimeImmutable $now, \DateTimeImmutable $deadline): TranslatableInterface
    {
        return t('support.digest.waiting', [
            'number' => $ticket->getId(),
            'user' => $ticket->getUser()->getId(),
            'hours' => intdiv(max(0, $now->getTimestamp() - $ticket->getLastMessageAt()->getTimestamp()), self::HOUR),
            'subject' => $this->kinds->titled($ticket),
            'overdue' => $ticket->getLastMessageAt() < $deadline ? 'yes' : 'no',
        ]);
    }
}
