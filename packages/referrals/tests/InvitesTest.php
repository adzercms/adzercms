<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals\Tests;

use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Tests\Account\Fixture\OpenPolicy;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Referrals\Invites;
use AdzerCMS\Referrals\Tests\Fixture\Gifts;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\RequestStack;

final class InvitesTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private const string PAGE = '/cabinet/invites';
    private const string FRIEND = 'friend@example.org';

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(self::MAIL);
        self::service(OpenPolicy::class)->registration = true;
        self::service(Gifts::class)->given = true;
        $this->anna = $this->record('79990000002', 'anna@example.org');
    }

    #[Group('ACMS-REF-0001')]
    #[Group('ACMS-REF-0002')]
    #[Group('ACMS-REF-0003')]
    #[Group('ACMS-REF-0004')]
    #[Group('ACMS-REF-0007')]
    #[Group('ACMS-CORE-1303')]
    #[Group('ACMS-US-0103')]
    public function testFriendSignsUpByTheLetterOnAnotherDeviceAndStaysWithTheInviter(): void
    {
        self::mockTime('2026-12-01 10:00');
        $link = $this->link($this->anna);
        self::assertStringStartsWith('http://localhost/?ref=', $link);

        $phone = $this->browser('Phone', '192.0.2.1');
        $phone->request('GET', $link);
        $phone->submit($phone->request('GET', '/register')->filter('form[method="post"]')->form(), ['contact' => self::FRIEND]);
        self::assertSame(1, preg_match('#/register/\S+#', $this->letterText(), $letter));

        $desktop = $this->browser('Desktop', '192.0.2.2');
        $desktop->submit($desktop->request('GET', $letter[0])->filter('form[data-autosubmit]')->form());

        $friend = self::service(UserRepository::class)->byLogin(self::FRIEND) ?? self::fail('the letter opened no record');
        self::assertSame($this->anna->getId(), self::service(Invites::class)->inviter($friend)?->getId());

        $friend->setName('Сергеева', 'Вера', null);
        $this->em->flush();
        $page = $this->visit($this->anna);
        self::assertSame(['1', 'Two mugs'], [self::tile($page, self::phrase('referrals.count')), self::tile($page, self::phrase('referrals.earned'))]);
        self::assertSame(['Вера', 'A mug'], [$page->filter('#rows tbody td:first-child')->text(), $page->filter('#rows tbody td:last-child')->text()]);
        self::assertStringNotContainsString(self::FRIEND, $page->filter('#rows')->html());

        $this->admin();
        self::assertCount(1, $this->arrive('/admin/users/'.$friend->getId())->filter('.info-value a[href$="/admin/users/'.$this->anna->getId().'"]'));
        self::assertSame('1', self::tile($this->arrive('/admin/users/'.$this->anna->getId()), self::phrase('referrals.count')));
    }

    #[Group('ACMS-REF-0002')]
    #[Group('ACMS-US-0103')]
    public function testTheLastLinkBeforeTheSignUpWinsAndAnArchivedInviterGetsNobody(): void
    {
        $boris = $this->record('79990000003');
        $gone = $this->record('79990000004');
        [$first, $last, $archived] = array_map($this->link(...), [$this->anna, $boris, $gone]);
        $this->reread($gone)->setStatus(Status::Archived);
        $this->em->flush();

        $visitor = $this->browser('Phone', '192.0.2.1');
        foreach ([$first, $last, $archived, '/?ref=unknown', '/?ref[]='.substr($first, -10)] as $address) {
            $visitor->request('GET', $address);
        }

        self::assertSame($boris->getId(), $this->registered($visitor)?->getId());
        self::assertNull($this->registered($this->browser('Desktop', '192.0.2.2')));
    }

    #[Group('ACMS-REF-0005')]
    #[Group('ACMS-REF-0006')]
    #[Group('ACMS-US-0103')]
    public function testSectionLivesByTheTermsOfARewardAndTheOpenRegistration(): void
    {
        foreach ([[true, true, 200], [false, true, 404], [true, false, 404]] as [$given, $registration, $status]) {
            self::service(Gifts::class)->given = $given;
            self::service(OpenPolicy::class)->registration = $registration;

            $this->client->loginUser($this->reread($this->anna));
            self::assertCount(200 === $status ? 1 : 0, $this->arrive('/profile')->filter('a.nav-item[href="'.self::PAGE.'"]'));
            $page = $this->client->request('GET', self::PAGE);
            self::assertResponseStatusCodeSame($status);
            self::assertSame(200 === $status ? ['A mug for a friend'] : [], $page->filter('.section p.muted')->extract(['_text']));
        }
    }

    private function link(User $user): string
    {
        return $this->visit($user)->filter('textarea.onboard')->text();
    }

    private function visit(User $user): Crawler
    {
        $this->client->loginUser($this->reread($user));

        return $this->arrive(self::PAGE);
    }

    private function registered(KernelBrowser $visitor): ?User
    {
        $visitor->request('GET', '/register');
        $stack = self::service(RequestStack::class);
        $stack->push($visitor->getRequest());
        try {
            return self::service(Invites::class)->inviter(self::service(Registration::class)->open());
        } finally {
            $stack->pop();
        }
    }
}
