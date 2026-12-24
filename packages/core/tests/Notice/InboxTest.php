<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Notice;

use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\CoreEvent;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Notice\Secret;
use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Notice\Fixture\Flare\FlareChannel;
use AdzerCMS\Core\Tests\Notice\Fixture\HouseEvent;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;

final class InboxTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    private const LETTER = ['subject' => 'Backup <7>', 'text' => 'Backup is done'];

    #[Group('ACMS-CORE-1326')]
    #[Group('ACMS-CORE-1328')]
    #[Group('ACMS-US-0109')]
    public function testEventIsKeptOncePerItemWithoutAnyChannelAndInQuietHours(): void
    {
        self::mockTime('2026-10-16 23:30:00');
        $this->configure([QuietHours::FROM => '22:00', QuietHours::TO => '07:00']);
        $user = $this->record('79990000020');
        $notifier = self::service(Notifier::class);

        self::assertNull($notifier->message($user, self::LETTER['subject'], self::LETTER['text'], 'backup.7'));
        $notifier->message($user, self::LETTER['subject'], self::LETTER['text'], 'backup.7');

        $kept = $this->kept($user);
        self::assertCount(1, $kept);
        self::assertSame(['Backup <7>', '<p class="message">Backup is done</p>', null], [$kept[0]->getTitle(), $kept[0]->getBody(), $kept[0]->getReadAt()]);
    }

    #[Group('ACMS-CORE-1312')]
    #[Group('ACMS-CORE-1326')]
    #[Group('ACMS-US-0105')]
    public function testAdvertisingIsKeptOnceByEveryServedUserAndSentToNoneWithoutConsent(): void
    {
        $this->configure(self::MAIL);
        $users = [$this->record('79990000020', 'human@example.org'), $this->record('79990000021')];
        $this->record('79990000022', 'gone@example.org')->delete();
        $this->em->flush();
        self::assertSame(array_map(static fn (User $user): ?int => $user->getId(), $users), self::service(AdvertisingConsent::class)->addressees());

        $notifier = self::service(Notifier::class);
        self::assertSame([], $notifier->each([$users[0]], HouseEvent::Sale, self::LETTER, 'sale.7'));
        self::assertSame([], $notifier->each($users, HouseEvent::Sale, self::LETTER, 'sale.7'));

        self::assertEmailCount(0);
        self::assertSame([1, 1], array_map(fn (User $user): int => \count($this->kept($user)), $users));
    }

    #[Group('ACMS-CORE-1327')]
    #[Group('ACMS-US-0109')]
    public function testSecretContactAndNamedChannelStayOutOfTheAccount(): void
    {
        $this->configure(self::MAIL + [FlareChannel::READY => '1']);
        $user = $this->record('79990000020', 'human@example.org');
        $notifier = self::service(Notifier::class);

        $notifier->notify($user, CoreEvent::Message, ['text' => new Secret('Code 1234')] + self::LETTER);
        $notifier->contact('human@example.org', CoreEvent::Message, self::LETTER, $user);
        $notifier->each([$user], CoreEvent::Message, self::LETTER, only: self::service(FlareChannel::class));

        self::assertSame([], $this->kept($user));
    }

    #[Group('ACMS-CORE-0130')]
    #[Group('ACMS-CORE-1326')]
    public function testLetterToAnAddressIsKeptByTheNamedUserOnly(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000020');
        $notifier = self::service(Notifier::class);

        $notifier->mail('order@example.org', CoreEvent::Message, self::LETTER);
        self::assertSame(0, self::service(CabinetNoticeRepository::class)->count([]));

        $notifier->mail('order@example.org', CoreEvent::Message, self::LETTER, user: $user);
        $notifier->mail(null, CoreEvent::Message, self::LETTER, user: $user);

        self::assertEmailCount(2);
        self::assertCount(2, $this->kept($user));
    }

    /** @return list<CabinetNotice> */
    private function kept(User $user): array
    {
        return self::service(CabinetNoticeRepository::class)->findBy(['user' => $user], ['id' => 'ASC']);
    }
}
