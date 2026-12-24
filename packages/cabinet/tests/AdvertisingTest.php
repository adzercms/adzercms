<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Tests;

use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Entity\Consent;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Notice\Status;
use AdzerCMS\Core\Repository\ConsentRepository;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Tests\Account\Fixture\OpenPolicy;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Notice\Fixture\HouseAdvertiser;
use AdzerCMS\Core\Tests\Notice\Fixture\HouseEvent;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;

final class AdvertisingTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private const NOTICES = '/profile?tab=notices';
    private const MARK = 'input[name="advertising"]';
    private const MAILBOX = 'human@example.org';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(self::MAIL);
    }

    #[Group('ACMS-CORE-1306')]
    #[Group('ACMS-CORE-1307')]
    #[Group('ACMS-US-0105')]
    public function testFormsAskForConsentOnlyOnASiteThatAdvertises(): void
    {
        self::service(OpenPolicy::class)->registration = true;
        self::assertCount(0, $this->client->request('GET', '/register')->filter(self::MARK));

        self::service(HouseAdvertiser::class)->subject = 'sales & news';
        $this->configure([Consents::ADVERTISING_URL => 'https://operator.example/advertising']);
        $mark = $this->client->request('GET', '/register')->filter(self::MARK);

        $label = $mark->closest('label') ?? self::fail('the mark has a label');

        self::assertNull($mark->attr('checked'), 'the mark is off by default');
        self::assertStringContainsString('sales & news', $label->text());
        self::assertSame('https://operator.example/advertising', $label->filter('a')->attr('href'));
    }

    #[Group('ACMS-CORE-1305')]
    #[Group('ACMS-CORE-1307')]
    #[Group('ACMS-US-0105')]
    public function testConsentOfRegistrationComesWithTheLinkOfTheLetter(): void
    {
        self::service(OpenPolicy::class)->registration = true;
        self::service(HouseAdvertiser::class)->subject = 'sales & news';

        $russian = ['HTTP_ACCEPT_LANGUAGE' => 'ru'];
        foreach (['marked@example.org' => 1, 'plain@example.org' => 0] as $contact => $given) {
            $page = $this->client->request('GET', '/register', server: $russian);
            $mark = $page->filter(self::MARK)->closest('label')?->text();
            $this->client->submit($page->filter('form[method="post"]')->form(), ['contact' => $contact] + (1 === $given ? ['advertising' => '1'] : []), $russian);
            self::assertSame(1, preg_match('#https?://[^/\s]+(/register/\S+)#', $this->letterText(), $link));
            $this->client->restart();

            $this->client->submit($this->client->request('GET', $link[1])->filter('form[data-autosubmit]')->form());
            $user = self::service(UserRepository::class)->byLogin($contact) ?? self::fail('the link opened no record');
            $consents = $this->consents($user);

            self::assertCount($given, $consents);
            self::assertSame($mark, $given ? $consents[0]->getText() : $mark, 'the consent keeps the text of the mark whatever the language of the browser that opens the link');
            $this->client->restart();
        }
    }

    #[Group('ACMS-CORE-1304')]
    #[Group('ACMS-CORE-1305')]
    #[Group('ACMS-CORE-1309')]
    #[Group('ACMS-US-0105')]
    public function testAdvertisingGoesByTheChoiceOfTheProfile(): void
    {
        $user = $this->reader();
        $notifier = self::service(Notifier::class);
        $context = ['subject' => 'Sale', 'text' => 'Mugs are cheaper'];
        self::assertNull($notifier->notify($user, HouseEvent::Sale, $context), 'no consent, no advertising');
        self::assertNull($notifier->mail('guest@example.org', HouseEvent::Sale, $context), 'an address without a record has given no consent');
        self::assertNotNull($notifier->notify($user, HouseEvent::Closing, $context), 'the other events of the module go');

        $this->client->loginUser($user);
        $this->client->submit($this->client->request('GET', self::NOTICES)->filter('form[action="/profile/notices"]')->form(), ['advertising' => '1']);
        self::assertNotNull($this->client->followRedirect()->filter(self::MARK)->attr('checked'));
        $user = $this->reread($user);
        self::assertCount(1, $notifier->each([$user, $this->record('79990000022', 'other@example.org')], HouseEvent::Sale, $context), 'the one without a consent is left out');

        $letter = $this->letter();
        $address = trim((string) $letter->getHeaders()->get('List-Unsubscribe')?->getBodyAsString(), '<>');
        self::assertStringContainsString('/unsubscribe/'.$user->getId().'/', $address);
        self::assertSame('List-Unsubscribe=One-Click', $letter->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString());
        self::assertStringContainsString($address, (string) $letter->getTextBody());
        self::assertStringContainsString('<a href="'.$address.'"', (string) $letter->getHtmlBody());

        $this->client->submit($this->client->request('GET', self::NOTICES)->filter('form[action="/profile/notices"]')->form(), ['advertising' => false]);
        $user = $this->reread($user);
        self::assertNull($notifier->notify($user, HouseEvent::Sale, $context));
        self::assertNotNull($this->consents($user)[0]->getWithdrawnAt());
    }

    #[Group('ACMS-CORE-1309')]
    public function testMessageOfAnotherChannelEndsWithTheAddressOfRefusal(): void
    {
        $this->configure(self::RELAY);
        $user = $this->agreed($this->reader());

        self::service(Notifier::class)->notify($user, HouseEvent::Sale, ['subject' => 'Sale', 'text' => 'Mugs are cheaper']);

        self::assertMatchesRegularExpression('#^Mugs are cheaper\n\n.+ http://localhost/unsubscribe/'.$user->getId().'/[0-9a-f]+$#', $this->texted());
    }

    #[Group('ACMS-CORE-1304')]
    #[Group('ACMS-CORE-1308')]
    #[Group('ACMS-US-0105')]
    public function testRefusalByTheAddressNeedsNoLoginAndHoldsTheDeferredLetter(): void
    {
        $clock = self::mockTime('2026-10-16 23:30:00');
        $this->configure([QuietHours::FROM => '22:00', QuietHours::TO => '07:00']);
        $user = $this->agreed($this->reader());
        $notice = self::service(Notifier::class)->notify($user, HouseEvent::Sale, ['subject' => 'Sale', 'text' => 'Mugs are cheaper']) ?? self::fail('the letter waits for the morning');
        $address = (string) parse_url((string) $notice->letter()->unsubscribe, \PHP_URL_PATH);

        $this->client->request('GET', substr($address, 0, -1).('0' === $address[-1] ? '1' : '0'));
        self::assertResponseStatusCodeSame(404);
        $page = $this->client->request('GET', $address);
        self::assertCount(1, $page->filter('form[method="post"] button'));
        self::assertNull($this->consents($user)[0]->getWithdrawnAt(), 'opening the address alone refuses nothing');

        $this->client->request('POST', $address, ['List-Unsubscribe' => 'One-Click']);
        self::assertResponseStatusCodeSame(200);
        $this->em->clear();
        self::assertNotNull($this->consents($user)[0]->getWithdrawnAt());
        self::assertCount(0, $this->client->request('GET', $address)->filter('form[method="post"]'));

        $clock->sleep(8 * 3600);
        self::assertSame('notices sent: 0, failed: 1', $this->notices());
        self::assertEmailCount(0);
        self::assertSame(Status::Failed, $this->em->find(Notice::class, $notice->getId())?->getStatus());
    }

    private function reader(): User
    {
        self::service(HouseAdvertiser::class)->subject = 'sales & news';

        return $this->record('79990000021', self::MAILBOX);
    }

    private function agreed(User $user): User
    {
        self::service(Consents::class)->accept($user, ConsentKind::Advertising);

        return $user;
    }

    /** @return list<Consent> */
    private function consents(User $user): array
    {
        return self::service(ConsentRepository::class)->findBy(['user' => $user->getId(), 'kind' => ConsentKind::Advertising]);
    }
}
