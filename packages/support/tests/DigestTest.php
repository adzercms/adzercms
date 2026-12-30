<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Tests;

use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\StaffDigest;
use AdzerCMS\Support\SupportEvent;
use AdzerCMS\Support\Tests\Fixture\KindFixture;
use AdzerCMS\Support\TicketKinds;
use AdzerCMS\Support\Tickets;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final class DigestTest extends SupportTestCase
{
    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-US-0010')]
    public function testStaffDigestCarriesOnlyTicketsWithoutAnAnswer(): void
    {
        $waiting = $this->ticket($this->member(), 'No connection');
        $answered = $this->ticket($this->member(), 'Invoice');
        $this->client->loginUser($this->staff);
        $this->reply($answered, 'Answered');

        $collected = self::service(StaffDigest::class)->collect();

        self::assertSame(['http://localhost/support/'.$waiting->getId()], array_map(static fn (DigestLine $line): ?string => $line->url, $collected['lines']), 'an answered ticket does not await the operator');
        self::assertEquals([t('support.digest.tickets', ['count' => 1])], $collected['summary']);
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
        self::assertEquals([new DigestLine(t('support.digest.waiting', ['number' => $ticket->getId(), 'user' => $user->getId(), 'hours' => 72, 'subject' => self::service(TicketKinds::class)->titled($ticket), 'overdue' => 'yes']), $page)], $digest->collect($now)['lines']);
    }

    #[Group('ACMS-SUP-0041')]
    #[Group('ACMS-US-0008')]
    #[Group('ACMS-US-0010')]
    public function testKindGivenByAModuleMarksTheTicketForStaffOnly(): void
    {
        $this->staff->setEmail('staff@site.test');
        $owner = $this->member();
        $plain = $this->ticket($owner, 'No {connection}');
        $marked = self::service(Tickets::class)->open($owner, 'Lamp {red}', self::support()->departments()[0], 'It blinks', kind: KindFixture::Repair);
        self::assertInstanceOf(Ticket::class, $marked);
        $page = \sprintf('/support/%d', $marked->getId());
        $texts = static fn (Crawler $nodes): array => $nodes->each(static fn (Crawler $node): string => trim($node->text()));

        $this->client->loginUser($this->staff);
        self::assertSame(['Repair'], $texts($this->client->request('GET', '/support')->filter('#rows tbody .badge-info')), 'a ticket of the form has no kind');
        self::assertSame(['Repair Lamp {red}'], $texts($this->client->request('GET', $page)->filter('.ticket-main h3')));
        self::assertSame([(string) $marked->getId()], self::firstCells($this->client->request('GET', '/support?kind='.KindFixture::Repair->value)->filter('#rows')));
        self::assertSame([], self::firstCells($this->client->request('GET', '/support?kind='.KindFixture::Return->value)->filter('#rows')));

        $this->client->loginUser($owner);
        $list = $this->client->request('GET', '/support');
        self::assertCount(0, $list->filter('#rows .badge-info, select[name="kind"]'), 'the owner sees neither the kind nor its filter');
        self::assertSame(['Lamp {red}'], $texts($this->client->request('GET', $page)->filter('.ticket-main h3')));

        $translator = self::service(TranslatorInterface::class);
        $lines = implode("\n", array_map(static fn (DigestLine $line): string => $line->text->trans($translator), self::service(StaffDigest::class)->collect()['lines']));
        $letters = implode("\n", array_map(static fn (Notice $notice): string => $notice->getBody(), $this->told(SupportEvent::TicketWaiting)));
        foreach ([$lines, $letters] as $text) {
            self::assertStringContainsString('Repair: Lamp {red}', $text);
            self::assertStringContainsString($plain->getSubject(), $text);
            self::assertStringNotContainsString('none', $text);
        }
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

            $collected = $digest->collect();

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
    }

    /** @return list<Notice> */
    private function told(SupportEvent $event): array
    {
        return self::service(NoticeRepository::class)->findBy(['event' => $event->key()], ['id' => 'ASC']);
    }
}
