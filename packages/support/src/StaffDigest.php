<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;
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
        private UrlGeneratorInterface $urls,
        private EntityManagerInterface $em,
        #[AutowireIterator(DigestSection::class)]
        private iterable $sections,
    ) {
    }

    /** @return array{summary: list<TranslatableInterface>, lines: list<DigestLine>, ids: list<int>} */
    public function collect(bool $fresh, ?\DateTimeImmutable $moment = null): array
    {
        $now = $moment ?? now();
        $deadline = $now->modify(sprintf('-%d hours', $this->support->overdueHours()));
        $tickets = $this->tickets->awaitingStaff($fresh);
        $summary = [];
        $lines = [];

        if ([] !== $tickets) {
            $summary[] = t('support.digest.tickets', ['count' => \count($tickets)]);
            $lines = self::shown(array_map(
                fn (Ticket $ticket): DigestLine => new DigestLine(
                    $fresh ? self::fresh($ticket) : self::waiting($ticket, $now, $deadline),
                    $this->urls->generate('support_ticket', ['id' => $ticket->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
                ),
                $tickets,
            ));
        }

        foreach ($fresh ? [] : $this->sections as $section) {
            $found = $section->lines();
            if ([] !== $found) {
                $summary[] = $section->summary(\count($found));
                $lines = [...$lines, ...self::shown($found)];
            }
        }

        return ['summary' => $summary, 'lines' => $lines, 'ids' => array_map(static fn (Ticket $ticket): int => (int) $ticket->getId(), $tickets)];
    }

    /** @param list<int> $ids */
    public function mark(array $ids): int
    {
        $moment = now();
        $marked = 0;

        foreach ($this->tickets->byIds($ids) as $ticket) {
            if (null === $ticket->getStaffNotifiedAt()) {
                $ticket->staffNotified($moment);
                ++$marked;
            }
        }

        $this->em->flush();

        return $marked;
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

    private static function fresh(Ticket $ticket): TranslatableInterface
    {
        return t('support.digest.fresh', [
            'number' => $ticket->getId(),
            'user' => $ticket->getUser()->getId(),
            'department' => $ticket->getDepartment(),
            'subject' => $ticket->getSubject(),
        ]);
    }

    private static function waiting(Ticket $ticket, \DateTimeImmutable $now, \DateTimeImmutable $deadline): TranslatableInterface
    {
        return t('support.digest.waiting', [
            'number' => $ticket->getId(),
            'user' => $ticket->getUser()->getId(),
            'hours' => intdiv(max(0, $now->getTimestamp() - $ticket->getLastMessageAt()->getTimestamp()), self::HOUR),
            'subject' => $ticket->getSubject(),
            'overdue' => $ticket->getLastMessageAt() < $deadline ? 'yes' : 'no',
        ]);
    }
}
