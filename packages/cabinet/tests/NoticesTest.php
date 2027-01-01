<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Tests;

use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

final class NoticesTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const LIST = '/notices';

    #[Group('ACMS-UI-0229')]
    #[Group('ACMS-US-0109')]
    public function testOpenedNoticeIsReadAndTheCountsFollowIt(): void
    {
        [$first, $second] = $this->told($user = $this->record('79990000020'));
        $this->client->loginUser($user);

        $page = $this->client->request('GET', self::LIST);
        self::assertResponseIsSuccessful();
        self::assertSame('2', $this->unread($page));
        self::assertCount(0, $page->filter('.sidebar-nav a[href="'.self::LIST.'"]'), 'the notices are opened from the bell');
        self::assertSame([$second->getTitle(), $first->getTitle()], $page->filter('#rows tbody a strong')->each(static fn (Crawler $title): string => $title->text()), 'the latest goes first, the unread are marked');

        $window = $this->fragment($this->address($first));
        self::assertSame([$first->getTitle(), 'Text of First'], [$window->filter('.modal-header h2')->text(), $window->filter('.modal-body .message')->text()]);
        $form = $window->filter('form[hx-post]');
        self::assertStringContainsString('#live-notices,', (string) $form->attr('hx-select-oob'));

        $answer = $this->post((string) $form->attr('hx-post'));
        self::assertResponseIsSuccessful();
        self::assertSame('1', $this->unread($answer), 'the answer brings the count of the page');
        self::assertCount(1, $answer->filter('#rows tbody tr'), 'the read one leaves the unread');
        self::assertCount(0, $this->fragment($this->address($first))->filter('form[hx-post]'), 'a read notice is not read again');

        $all = $this->client->request('GET', self::LIST.'?tab=all')->filter('#rows tbody a');
        self::assertSame([$second->getTitle(), $first->getTitle()], $all->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(1, $all->filter('strong'));
    }

    #[Group('ACMS-US-0109')]
    public function testAllNoticesAreReadByOneButton(): void
    {
        $this->told($user = $this->record('79990000020'));
        $this->told($other = $this->record('79990000021'));
        $this->client->loginUser($user);

        $this->client->submit($this->client->request('GET', self::LIST)->filter('#live-notices-read')->form());
        $page = $this->client->followRedirect();

        self::assertSame('0', $this->unread($page));
        self::assertNotNull($page->filter('#live-notices-read')->attr('hidden'));
        self::assertCount(2, $page->filter('#rows tbody tr'), 'the read ones stay among all');
        self::assertSame(2, self::service(CabinetNoticeRepository::class)->count(['user' => $other, 'readAt' => null]), 'the notices of another user stay unread');
    }

    #[Group('ACMS-UI-0303')]
    #[Group('ACMS-US-0109')]
    public function testBellOpensLatestNoticesAndReadsThemAllOnThePageItStandsOn(): void
    {
        [$first, $second] = $this->told($user = $this->record('79990000020'));
        $this->told($this->record('79990000021'));
        $this->client->loginUser($user);
        $address = (string) $this->client->request('GET', '/profile')->filter('#bell-menu > [data-latest]')->attr('data-latest');

        $window = $this->fragment($address);
        self::assertSame([$this->address($second), $this->address($first)], $window->filter('[data-record]')->extract(['data-record']), 'the latest goes first');
        self::assertCount(2, $window->filter('[data-record] strong'), 'the unread are marked');
        self::assertSame(self::LIST.'?tab=all', $window->filter('.bell-all')->attr('href'));

        $form = $window->filter('form');
        $this->post((string) $form->attr('action'), ['back' => '/profile']);
        self::assertResponseRedirects('/profile');
        $window = $this->fragment($address);
        self::assertSame([2, 0, 0], [$window->filter('[data-record]')->count(), $window->filter('[data-record] strong')->count(), $window->filter('form')->count()]);
    }

    #[Group('ACMS-US-0109')]
    public function testForeignNoticeIsNotOpenedAndTheOperatorInTheAccountReadsNothing(): void
    {
        [$notice] = $this->told($user = $this->record('79990000020'));
        $this->client->loginUser($this->record('79990000021'));
        $this->fragment($this->address($notice));
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->post($this->address($notice).'/read');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->admin('79990000022');
        $this->arrive(self::LIST.'?_switch_user='.$user->getUserIdentifier());
        self::assertCount(0, $this->fragment($this->address($notice))->filter('form[hx-post]'));
        $this->post($this->address($notice).'/read');
        $this->post(self::LIST.'/read');
        self::assertSame(2, self::service(CabinetNoticeRepository::class)->count(['user' => $user, 'readAt' => null]));
    }

    /** @return list<CabinetNotice> */
    private function told(User $user): array
    {
        foreach (['First', 'Second'] as $subject) {
            self::service(Notifier::class)->message($user, $subject, 'Text of '.$subject);
        }

        return self::service(CabinetNoticeRepository::class)->findBy(['user' => $user], ['id' => 'ASC']);
    }

    private function unread(Crawler $page): string
    {
        return $page->filter('#live-notices')->text();
    }

    private function address(CabinetNotice $notice): string
    {
        return self::LIST.'/'.$notice->getId();
    }
}
