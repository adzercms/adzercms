<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing\Tests;

use AdzerCMS\Contracts\Notice\BotGateway;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Notice\MailChannel;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Notice\Status;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Notice\Fixture\Chime\ChimeGateway;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelayGateway;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mailing\Broadcasts;
use AdzerCMS\Mailing\MailingEvent;
use AdzerCMS\Mailing\Tests\Fixture\CommentAudience;
use AdzerCMS\Mailing\UserMessages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;

final class BroadcastTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;
    use Queries;

    private const BODY = 'Works from 10 to 12';
    private const CHIME = [ChimeGateway::SETTINGS.Switches::ENABLED => '1', ChimeGateway::SETTINGS.BotGateway::TOKEN => 'chime-token'];
    private const QUIET = [QuietHours::FROM => '22:00', QuietHours::TO => '07:00'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
    }

    /** @return iterable<string, array{array<string, string>, int}> */
    public static function scopes(): iterable
    {
        yield 'everyone by the first channel of each' => [[], 4];
        yield 'everyone hearing messages' => [['channel' => 'sms'], 2];
        yield 'everyone hearing mail' => [['channel' => 'mail'], 2];
        yield 'selection of a module' => [['scope' => CommentAudience::KEY, CommentAudience::KEY => 'North'], 2];
        yield 'selection of a module by a channel its users lack' => [['scope' => CommentAudience::KEY, CommentAudience::KEY => 'South', 'channel' => 'sms'], 0];
        yield 'unknown value of a selection takes its first' => [['scope' => CommentAudience::KEY, CommentAudience::KEY => 'East'], 2];
    }

    /** @param array<string, string> $query */
    #[DataProvider('scopes')]
    #[Group('ACMS-CORE-0146')]
    #[Group('ACMS-CORE-1078')]
    #[Group('ACMS-US-0005')]
    public function testRecipientsFollowScopeAndChannel(array $query, int $count): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $this->record('79991234561')->setComment('North');
        $this->record('79991234562', 'south@example.org')->setPhone(null)->setComment('South');
        $this->record('79991234563', 'north@example.org')->setComment('North')->mute(['sms']);
        $this->record('79991234564', 'gone@example.org')->setComment('North')->delete();
        $this->em->flush();

        $scope = $this->fragment('/admin/notices/recipients?'.http_build_query($query));

        self::assertSame((string) $count, self::tile($scope, self::phrase('mailing.recipients')));
        self::assertCount(isset($query['scope']) ? 1 : 0, $scope->filter(\sprintf('select[name="%s"]', CommentAudience::KEY)), 'the selection of a module brings its field');
    }

    #[Group('ACMS-CORE-1398')]
    #[Group('ACMS-US-0005')]
    public function testRecipientsComeWithThePageAndAreCountedAnewByTheButton(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $this->record('79991234561');
        $counted = static fn (Crawler $page): string => self::tile($page, self::phrase('mailing.recipients'));
        self::assertSame('2', $counted($this->arrive('/admin/notices')));

        $this->record('79991234562');
        $page = $this->arrive('/admin/notices');
        self::assertSame('2', $counted($page), 'the page takes the count of the snapshot');
        self::assertSame('3', $counted($this->fragment((string) $page->filter('#scope button[hx-headers]')->attr('hx-get'), rescan: true)));
    }

    #[Group('ACMS-TEST-0034')]
    #[Group('ACMS-US-0005')]
    public function testRecipientsAreCountedByOneQuery(): void
    {
        $this->configure(self::MAIL + self::CHIME);

        $this->assertListingKeepsItsQueries('/admin/notices/recipients', function (int $from, int $to): void {
            for ($number = $from; $number <= $to; ++$number) {
                $user = $this->record(\sprintf('7999300%04d', $number), \sprintf('row%d@example.org', $number));
                $this->em->persist(new ConnectedService($user, ChimeGateway::SERVICE, 'chime-'.$number, null));
            }
            $this->em->flush();
        }, rescan: true);
    }

    #[Group('ACMS-CORE-0121')]
    #[Group('ACMS-CORE-0146')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastGoesToEachByItsChannelIntoItsJournal(): void
    {
        $this->configure(self::MAIL + self::RELAY + self::CHIME);
        $chimed = $this->record('79991234561', 'chimed@example.org');
        $this->em->persist(new ConnectedService($chimed, ChimeGateway::SERVICE, 'chime-1', null));
        $mailed = $this->record('79991234562', 'mailed@example.org')->setPhone(null);
        $this->em->flush();

        $queued = $this->broadcast(['channel' => '']);

        self::assertSame(self::phrase('mailing.flash.queued', ['recipients' => 3]), self::toast($queued, 'success'));
        self::assertSame(1, self::queued($queued));
        self::assertSame([], self::service(NoticeRepository::class)->findAll(), 'the form leaves the sending to the job');
        self::assertStringEndsWith('sent 3, failed 0', $this->mailing());
        self::assertSame('', $this->mailing(), 'a sent broadcast leaves the queue');
        self::assertSame(['chime', 'mail'], [$this->notice($chimed)->getChannel(), $this->notice($mailed)->getChannel()]);
        self::assertSame([['chime-1', self::BODY]], self::service(ChimeGateway::class)->sent);
        self::assertCount(1, $this->client->request('GET', '/admin/notices?tab=mail')->filter('tbody tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), 'mailed@example.org')));
    }

    #[Group('ACMS-CORE-0146')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastKeepsToTheChosenChannel(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('79991234561', 'human@example.org');
        $this->em->flush();

        $this->broadcast(['channel' => ContactKind::Email->channel()]);

        self::assertStringEndsWith('sent 1, failed 0', $this->mailing());
        self::assertSame(ContactKind::Email->channel(), $this->notice($user)->getChannel(), 'the chosen channel does not give way to the phone');
        self::assertSame([], self::service(RelayGateway::class)->sent);
    }

    #[Group('ACMS-CORE-1260')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastWaitsInQueueForItsChannel(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $this->record('79991234561', 'human@example.org');
        $this->broadcast(['channel' => ContactKind::Email->channel()]);
        $this->configure([MailChannel::HOST => '']);

        self::assertSame('', $this->mailing());
        self::assertStringContainsString(self::phrase('mailing.refusal.channel'), $this->client->request('GET', '/admin/notices')->filter('#queue tbody tr')->text());

        $this->configure(self::MAIL);
        self::assertStringEndsWith('sent 1, failed 0', $this->mailing());
        self::assertSame([], self::service(RelayGateway::class)->sent);
    }

    #[Group('ACMS-CORE-0131')]
    #[Group('ACMS-CORE-1260')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastWaitsInQueueForEndOfQuiet(): void
    {
        $clock = self::mockTime('2026-10-16 23:30:00');
        $this->configure(self::MAIL + self::QUIET);
        $user = $this->record('79991234561', 'human@example.org');

        self::assertSame(1, self::queued($this->broadcast(['channel' => ''])));
        self::assertSame('', $this->mailing());
        self::assertSame([], self::service(NoticeRepository::class)->findAll());

        $clock->sleep(8 * 3600);
        self::assertStringEndsWith('sent 1, failed 0', $this->mailing());
        self::assertSame(Status::Sent, $this->notice($user)->getStatus());
    }

    #[Group('ACMS-CORE-1260')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastTakenOutOfQueueIsNotSent(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $drop = $this->broadcast(['channel' => ''])->filter('#queue .row-actions form')->form();

        $this->client->submit($drop);
        $dropped = $this->client->followRedirect();
        self::assertSame(self::phrase('mailing.flash.dropped'), self::toast($dropped, 'success'));
        self::assertSame(0, self::queued($dropped));
        self::assertSame('', $this->mailing());
        self::assertSame([], self::service(NoticeRepository::class)->findAll());

        $this->client->submit($drop);
        self::assertSame(self::phrase('mailing.refusal.finished'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-CORE-0129')]
    #[Group('ACMS-CORE-1261')]
    public function testBroadcastCutShortGoesOnWithTheRestPastMidnight(): void
    {
        $clock = self::mockTime('2026-10-16 23:59:00');
        $this->configure(self::CHIME);
        foreach (['chime-1', 'chime-2'] as $at => $profile) {
            $this->em->persist(new ConnectedService($this->record('7999123456'.$at), ChimeGateway::SERVICE, $profile, null));
        }
        $this->em->flush();
        $this->broadcast(['channel' => '']);
        $gateway = self::service(ChimeGateway::class);

        $gateway->crashesAt = 'chime-2';
        try {
            $this->mailing();
            self::fail('the run is not cut short');
        } catch (\DomainException) {
            $gateway->crashesAt = null;
        }
        $clock->sleep(120);

        self::assertStringEndsWith('sent 1, failed 0', $this->mailing());
        self::assertSame([['chime-1', self::BODY], ['chime-2', self::BODY]], $gateway->sent);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function refusals(): iterable
    {
        yield 'empty' => [['body' => ' '], 'mailing.refusal.empty'];
        yield 'past the limit' => [['body' => str_repeat('a', Broadcasts::LIMIT + 1)], 'mailing.refusal.long'];
        yield 'channel not set up' => [['channel' => 'chime'], 'mailing.refusal.channel'];
        yield 'nobody in the scope' => [['scope' => CommentAudience::KEY, CommentAudience::KEY => 'South'], 'mailing.refusal.nobody'];
        yield 'no scope' => [['scope' => ''], 'mailing.refusal.scope'];
        yield 'scope of no module' => [['scope' => 'gone'], 'mailing.refusal.scope'];
        yield 'value gone from the selection' => [['scope' => CommentAudience::KEY, CommentAudience::KEY => 'East'], 'mailing.refusal.scope'];
    }

    /** @param array<string, string> $fields */
    #[DataProvider('refusals')]
    #[Group('ACMS-CORE-0146')]
    #[Group('ACMS-CORE-1078')]
    #[Group('ACMS-US-0005')]
    public function testBroadcastOutOfItsBoundsIsRefused(array $fields, string $reason): void
    {
        $this->configure(self::MAIL + self::RELAY);

        $refused = $this->broadcast($fields + ['channel' => '']);

        self::assertSame(self::phrase($reason, ['limit' => Broadcasts::LIMIT]), self::toast($refused, 'error'));
        self::assertSame(0, self::queued($refused));
    }

    #[Group('ACMS-UI-0261')]
    #[Group('ACMS-US-0005')]
    public function testJournalOfEveryChannelIsATabNextToTheBroadcast(): void
    {
        $this->configure(self::RELAY);

        $mail = $this->client->request('GET', '/admin/notices?tab=mail');
        $row = $mail->filter('main .tabs');
        self::assertCount(1, $row);
        self::assertSame(
            ['', ...array_map(static fn (Channel $channel): string => $channel->key(), self::service(Channels::class)->all())],
            $row->filter('a')->each(static fn (Crawler $tab): string => self::tab((string) $tab->attr('href'))),
        );
        self::assertSame(self::phrase('mailing.unconfigured'), trim($mail->filter('.flash-error')->text()));

        $sms = $this->client->request('GET', '/admin/notices?tab=sms');
        self::assertSame('sms', self::tab((string) $sms->filter('main .tabs a.active')->attr('href')));
        self::assertCount(0, $sms->filter('.flash-error'));
    }

    #[Group('ACMS-FLOW-0002')]
    #[Group('ACMS-US-0005')]
    public function testJournalIsNarrowedToAPeriod(): void
    {
        self::mockTime('2025-03-10 10:00');
        $this->em->persist(new Notice(null, MailingEvent::Broadcast->key(), 'mail', 'march@example.org', self::BODY));
        self::mockTime('2026-12-01 10:00');
        $this->em->persist(new Notice(null, MailingEvent::Broadcast->key(), 'mail', 'december@example.org', self::BODY));
        $this->em->flush();
        $journal = '/admin/notices?tab=mail';

        $all = $this->fragment($journal);
        $march = $this->fragment($journal.'&scale=month&year=2025&month=3');

        self::assertCount(2, $all->filter('tbody tr'));
        self::assertSame(['2025', '2026'], $march->filter('select[name="year"] option')->each(static fn (Crawler $year): string => (string) $year->attr('value')));
        self::assertCount(1, $march->filter('tbody tr'));
        self::assertStringContainsString('march@example.org', $march->filter('tbody tr')->text());
    }

    #[Group('ACMS-CORE-0118')]
    #[Group('ACMS-US-0003')]
    public function testCardOfTheUserListsMessagesOfEveryChannel(): void
    {
        $user = $this->record('79991234561', 'own@example.org');
        $refused = (new Notice($user, MailingEvent::Broadcast->key(), 'mail', 'own@example.org', self::BODY))->fail('550 mailbox unavailable');
        $this->em->persist($refused);
        $this->em->persist(new Notice($user, MailingEvent::Broadcast->key(), 'gone', '79991234561', self::BODY));
        $this->em->persist(new Notice($this->record('79991234562'), MailingEvent::Broadcast->key(), 'mail', 'other@example.org', self::BODY));
        $this->em->flush();
        $tab = \sprintf('/admin/users/%d?tab=%s', $user->getId(), UserMessages::KEY);

        $all = $this->fragment($tab);
        $mail = $this->fragment($tab.'&channel=mail');

        self::assertCount(2, $all->filter('tbody tr'), 'messages of the user only, the ones of a removed channel too');
        self::assertCount(1, $mail->filter('tbody tr'));
        self::assertStringContainsString('550 mailbox unavailable', $mail->filter('tbody tr')->text());
    }

    /** @param array<string, string> $fields */
    private function broadcast(array $fields): Crawler
    {
        $this->post('/admin/notices/broadcast', $fields + ['body' => self::BODY, 'scope' => Broadcasts::EVERYONE]);

        return $this->client->followRedirect();
    }

    private function mailing(): string
    {
        $run = self::command('adzercms:mailing');
        self::assertSame(Command::SUCCESS, $run->execute([]));

        return trim($run->getDisplay());
    }

    private static function queued(Crawler $page): int
    {
        return $page->filter('#queue tbody tr')->count();
    }

    private function notice(User $user): Notice
    {
        return self::service(NoticeRepository::class)->findOneBy(['user' => $user]) ?? self::fail('the record got nothing');
    }

    private static function tab(string $href): string
    {
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $query);

        return \is_string($query['tab'] ?? null) ? $query['tab'] : '';
    }
}
