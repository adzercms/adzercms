<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Tests;

use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\StaffDigest;
use AdzerCMS\Support\SupportEvent;
use AdzerCMS\Support\Tickets;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;

use function Symfony\Component\Translation\t;

final class DigestTest extends SupportTestCase
{
    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-SUP-0040')]
    #[Group('ACMS-US-0010')]
    public function testStaffDigestCarriesWaitingTicketsAndMarksTheNotifiedOnes(): void
    {
        $digest = self::service(StaffDigest::class);
        $user = $this->member();
        $waiting = $this->ticket($user, 'No connection');
        $answered = $this->ticket($this->member(), 'Invoice');
        $this->client->loginUser($this->staff);
        $this->reply($answered, 'Answered');

        $collected = $digest->collect(false);

        self::assertSame([(int) $waiting->getId()], $collected['ids'], 'an answered ticket does not await the operator');
        self::assertEquals([t('support.digest.tickets', ['count' => 1])], $collected['summary']);

        self::assertSame(1, $digest->mark($collected['ids']));
        self::assertSame([], $digest->collect(true)['ids'], 'a notified ticket does not go to the event digest');
        self::assertSame([(int) $waiting->getId()], $digest->collect(false)['ids'], 'the daily digest keeps the ticket until the answer');
    }

    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-SUP-0037')]
    #[Group('ACMS-US-0010')]
    public function testStaffDigestMarksOverdueTicketsByTheirWaitingTime(): void
    {
        $now = new \DateTimeImmutable('2026-10-16 12:00');
        $user = $this->member();
        $ticket = $this->ticket($user, 'No connection');
        $ticket->touch($now->modify('-3 days'));
        $this->em->flush();
        $digest = self::service(StaffDigest::class);

        $page = 'http://localhost/support/'.$ticket->getId();
        self::assertEquals([new DigestLine(t('support.digest.waiting', ['number' => $ticket->getId(), 'user' => $user->getId(), 'hours' => 72, 'subject' => 'No connection', 'overdue' => 'yes']), $page)], $digest->collect(false, $now)['lines']);
        self::assertEquals([new DigestLine(t('support.digest.fresh', ['number' => $ticket->getId(), 'user' => $user->getId(), 'department' => $ticket->getDepartment(), 'subject' => 'No connection']), $page)], $digest->collect(true, $now)['lines']);
    }

    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-US-0010')]
    public function testStaffDigestCutsLongSectionByTheRestAndIsEmptyWithoutDeeds(): void
    {
        $digest = self::service(StaffDigest::class);
        $opened = 0;

        foreach ([[0, 0, null], [StaffDigest::SHOWN, StaffDigest::SHOWN, null], [StaffDigest::SHOWN + 2, StaffDigest::SHOWN + 1, 2]] as [$waiting, $lines, $rest]) {
            for (; $opened < $waiting; ++$opened) {
                $this->ticket($this->member(), \sprintf('Request %d', $opened));
            }

            $collected = $digest->collect(false);

            self::assertCount($lines, $collected['lines'], \sprintf('%d waiting', $waiting));
            self::assertSame(0 === $waiting, [] === $collected['summary'], 'no deeds — no summary');
            if (null !== $rest) {
                self::assertEquals(new DigestLine(t('support.digest.more', ['count' => $rest])), end($collected['lines']), 'the last line names the rest');
            }
        }
    }

    #[Group('ACMS-SUP-0039')]
    #[Group('ACMS-US-0010')]
    public function testAdministratorsHearOfATicketOnceEachTimeItStartsWaiting(): void
    {
        $this->staff->setEmail('staff@site.test');
        $user = $this->member();
        $tickets = self::service(Tickets::class);

        $ticket = $this->ticket($user, 'No connection');
        $tickets->reply($ticket, $user, false, 'The lamp is red');
        $tickets->reply($ticket, $this->staff, true, 'Restart it');
        $tickets->reply($ticket, $user, false, 'It is red again');
        $tickets->reply($ticket, $user, false, 'Still red');

        $sent = $this->told(SupportEvent::TicketWaiting);
        self::assertSame(['staff@site.test', 'staff@site.test'], array_map(static fn (Notice $notice): string => $notice->getRecipient(), $sent), 'the new ticket and the first message after the answer');
        foreach ([(string) $ticket->getId(), self::service(LoginNames::class)->of($user), $ticket->getDepartment(), 'No connection', 'http://localhost/support/'.$ticket->getId()] as $part) {
            self::assertStringContainsString($part, $sent[0]->getBody());
        }
    }

    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-SUP-0039')]
    #[Group('ACMS-US-0010')]
    public function testDailyJobTellsAdministratorsTheirDeedsOnceADay(): void
    {
        $this->staff->setEmail('staff@site.test');
        $job = self::command('adzercms:digest');

        self::assertSame(Command::SUCCESS, $job->execute([]));
        self::assertSame(0, self::service(NoticeRepository::class)->count(['event' => SupportEvent::StaffDigest->key()]), 'no deeds — no notice');

        $ticket = $this->ticket($this->member(), 'No connection');
        $job->execute([]);
        $job->execute([]);

        $sent = $this->told(SupportEvent::StaffDigest);
        self::assertCount(1, $sent);
        foreach ([self::phrase('support.digest.tickets', ['count' => 1]), 'No connection', 'http://localhost/support/'.$ticket->getId()] as $part) {
            self::assertStringContainsString($part, $sent[0]->getBody());
        }

        $job->execute(['--json' => true]);
        self::assertSame([$ticket->getId()], json_decode($job->getDisplay(), true)['ids']);
    }

    /** @return list<Notice> */
    private function told(SupportEvent $event): array
    {
        return self::service(NoticeRepository::class)->findBy(['event' => $event->key()], ['id' => 'ASC']);
    }
}
