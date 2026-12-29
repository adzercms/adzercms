<?php

declare(strict_types=1);

namespace AdzerCMS\BankTransfer\Tests;

use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\BankTransfer\LiveTransfers;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentConfirmed;
use AdzerCMS\Payments\PaymentConfirming;
use AdzerCMS\Payments\PaymentRevoked;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Realtime\Tests\Heralded;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class BankTransferTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Heralded;

    private const BACK = 'https://village.example.org/balance';
    private const CARD = '2200 0000 0000 0000';
    private const PHONE = '+7 900 000-00-00';
    private const NOTE = 'Payments are taken by transfer for now';

    /** @var list<object> */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([BankTransferService::CARD => self::CARD, BankTransferService::PHONE => self::PHONE, BankTransferService::BANK => 'Village bank', BankTransferService::NOTE => self::NOTE]);
        $dispatcher = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        foreach ([PaymentConfirming::class, PaymentConfirmed::class, PaymentRevoking::class, PaymentRevoked::class] as $event) {
            $dispatcher->addListener($event, function (object $happened): void {
                $this->events[] = $happened;
            });
        }
    }

    #[Group('ACMS-PAY-0052')]
    public function testTransferIsReadyByCardOrPhoneAndKeepsNoCard(): void
    {
        $service = self::service(PaymentService::class);

        self::assertSame([BankTransferService::METHOD], array_keys($service->methods()));
        self::assertFalse($service->saves());
        self::assertSame([], $service->origins());

        $transfer = self::service(BankTransferService::class);
        self::assertSame(BankTransferService::DEFAULT_DAYS, $transfer->lifetime()->d, 'the default payment term');
        $this->configure([BankTransferService::DAYS => '0']);
        self::assertSame(1, $transfer->lifetime()->d, 'a day at least');

        $this->unconfigure(BankTransferService::CARD);
        self::assertTrue($service->ready(), 'the phone alone is enough');

        $this->unconfigure(BankTransferService::PHONE);
        self::assertFalse($service->ready());
        self::assertSame([], $service->methods());
    }

    #[Group('ACMS-FLOW-0006')]
    #[Group('ACMS-PAY-0006')]
    #[Group('ACMS-PAY-0045')]
    #[Group('ACMS-UI-0002')]
    public function testPageGivesDetailsToCopyWithPayerAsComment(): void
    {
        $payment = $this->order('payer-7');
        $page = $this->client->request('GET', '/payment/'.$payment->getNumber());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::NOTE, $page->filter('.pay')->text(), 'the operator note');
        self::assertStringContainsString(self::phrase('bank_transfer.page.until', ['at' => $payment->getExpiresAt()]), $page->filter('.pay')->text(), 'the payment term');
        self::assertSame(
            [self::CARD, self::PHONE, 'payer-7', '250'],
            array_map(static fn (string $key): ?string => $page->filter('#transfer-'.$key)->attr('value'), ['card', 'phone', 'comment', 'amount']),
        );
        self::assertCount(4, $page->filter('.pay [data-copy]'), 'card, phone, comment and amount are copied');
        self::assertCount(0, $page->filter('[hx-get]'), 'the page does not wait for the outcome');
        self::assertSame(self::BACK, $page->filter('.pay-methods a')->attr('href'));

        $this->unconfigure(BankTransferService::PHONE);
        $page = $this->client->request('GET', '/payment/'.$this->order(null)->getNumber());

        self::assertCount(0, $page->filter('#transfer-phone'), 'an empty setting is not shown');
        self::assertSame('Hosting', $page->filter('#transfer-comment')->attr('value'), 'the description without a payer');

        $this->client->loginUser($this->record('79990000003'));
        $page = $this->client->request('GET', '/payment/'.$payment->getNumber());

        self::assertCount(1, $page->filter('.panel-header details.menu'), 'a signed-in payer keeps the frame of the cabinet');
    }

    #[Group('ACMS-PAY-0043')]
    #[Group('ACMS-PAY-0046')]
    #[Group('ACMS-US-0066')]
    public function testOperatorConfirmsAwaitingAndCancelledTransferByItsButtonOnce(): void
    {
        self::mockTime('2026-08-10 10:00');
        $late = $this->order('payer-1');
        self::mockTime('2026-08-12 10:00');
        self::command('adzercms:payments')->execute([]);
        $awaiting = $this->order('payer-2');
        $this->admin();

        $list = $this->client->request('GET', '/admin/transfers');
        self::assertSame(['payer-2'], self::comments($list));
        $named = ['amount' => self::phrase(Money::rubles($awaiting->getAmount())), 'comment' => 'payer-2'];
        self::assertSame(
            [
                ['/admin/transfers/'.$awaiting->getNumber().'/cancel', self::phrase('bank_transfer.cancel.question', $named)],
                ['/admin/transfers/'.$awaiting->getNumber(), self::phrase('bank_transfer.confirm.question', $named)],
            ],
            $list->filter('.row-actions form')->each(static fn (Crawler $form): array => [$form->attr('action'), $form->attr('data-confirm')]),
            'the row buttons cancel and confirm by the payment amount after a question naming it',
        );
        self::assertCount(0, $list->filter('[data-record], .row-actions input[name=amount]'), 'no amount is entered');
        self::assertSame(['payer-1'], self::comments($this->client->request('GET', '/admin/transfers?status=cancelled')));

        $amount = $late->getAmount();
        $this->post('/admin/transfers/'.$late->getNumber(), ['back' => '/admin/transfers?status=cancelled']);
        self::assertResponseRedirects('/admin/transfers?status=cancelled', message: 'the confirmation returns to the same cut of the list');
        $late = $this->reread($late);
        self::assertSame([PaymentStatus::Confirmed, $amount], [$late->getStatus(), $late->getAmount()], 'the cancelled payment is confirmed by its amount');
        self::assertSame([PaymentConfirming::class, PaymentConfirmed::class], array_map(get_class(...), $this->events));

        $this->post('/admin/transfers/'.$late->getNumber());
        self::assertResponseStatusCodeSame(404);
        self::assertCount(2, $this->events, 'the repeat credits nothing');
        self::assertSame(PaymentStatus::Pending, $this->reread($awaiting)->getStatus());

        $this->post('/admin/transfers/'.$awaiting->getNumber().'/cancel');
        self::assertResponseRedirects('/admin/transfers');
        self::assertSame(PaymentStatus::Cancelled, $this->reread($awaiting)->getStatus());
        self::assertSame(
            ['/admin/transfers/'.$awaiting->getNumber()],
            $this->client->request('GET', '/admin/transfers?status=cancelled')->filter('.row-actions form')->each(static fn (Crawler $form): ?string => $form->attr('action')),
            'a cancelled transfer is still credited and is not cancelled twice',
        );
        $this->post('/admin/transfers/'.$awaiting->getNumber().'/cancel');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-PAY-0054')]
    #[Group('ACMS-UI-0196')]
    #[Group('ACMS-US-0066')]
    public function testNewExpiredAndConfirmedTransfersRefreshListOfOperators(): void
    {
        $this->herald(new LiveTransfers());
        $staff = [['staff:localhost']];

        self::mockTime('2026-08-10 10:00');
        $this->order('payer-1');
        self::assertSame($staff, $this->released(), 'a new transfer reaches the list and the menu counter of the operators');

        self::mockTime('2026-08-12 10:00');
        self::command('adzercms:payments')->execute([]);
        self::assertSame($staff, $this->released(), 'the cancellation by the term moves the transfer to its tab');

        $awaiting = $this->order('payer-2');
        $this->released();
        self::service(PaymentService::class)->conclude(new PaymentCallback($awaiting->getNumber(), PaymentStatus::Confirmed));
        self::assertSame($staff, $this->released(), 'the confirmed transfer leaves the list of every operator');

        $this->admin();
        self::assertCount(1, $this->client->request('GET', '/admin/transfers')->filter('#rows[data-live]'), 'the transfer list is a live block');
    }

    /** @return iterable<string, array{string, PaymentStatus}> */
    public static function revocations(): iterable
    {
        yield 'within the term the payment awaits again' => ['2026-08-11 10:00', PaymentStatus::Pending];
        yield 'past the term the payment is cancelled' => ['2026-08-13 10:00', PaymentStatus::Cancelled];
    }

    #[Group('ACMS-PAY-0049')]
    #[Group('ACMS-US-0066')]
    #[DataProvider('revocations')]
    public function testOperatorRevokesConfirmedTransferOnce(string $at, PaymentStatus $status): void
    {
        self::mockTime('2026-08-10 10:00');
        $payment = $this->order('payer-1');
        $service = self::service(PaymentService::class);
        $service->conclude(new PaymentCallback($payment->getNumber(), PaymentStatus::Confirmed));
        self::mockTime($at);
        $confirmed = \count($this->events);

        self::assertTrue($service->revoke($this->reread($payment)));
        $payment = $this->reread($payment);
        self::assertSame([$status, null], [$payment->getStatus(), $payment->getConfirmedAt()]);
        self::assertSame([PaymentRevoking::class, PaymentRevoked::class], array_map(get_class(...), \array_slice($this->events, $confirmed)));

        self::assertFalse($service->revoke($payment), 'an unconfirmed payment is not revoked');
        self::assertCount($confirmed + 2, $this->events);
    }

    #[Group('ACMS-US-0066')]
    public function testTransfersSortByPayerOrDescriptionInItsPlace(): void
    {
        $this->order('I-payer');
        $this->order(null);
        $this->order('A-payer');
        $this->admin();

        self::assertSame(['A-payer', 'Hosting', 'I-payer'], self::comments($this->client->request('GET', '/admin/transfers?sort=comment&order=asc')),
            'a transfer without payer sorts by the description shown in its place');
    }

    #[Group('ACMS-PAY-0050')]
    #[Group('ACMS-US-0066')]
    public function testTransferCommentOfRecordLoginShowsItsUser(): void
    {
        $payer = $this->record('79990000002')->setComment('Village shop');
        $this->admin();
        $this->order('u'.$payer->getId());
        $this->order('payer-1');

        $cells = $this->client->request('GET', '/admin/transfers?sort=comment&order=asc')->filter('tbody tr td:first-child');
        self::assertSame([[null, 'payer-1', null], ['/admin/users/'.$payer->getId(), 'u'.$payer->getId(), 'Village shop']],
            $cells->each(static fn (Crawler $cell): array => $cell->filter('a')->count() > 0
                ? [$cell->filter('a')->attr('href'), $cell->filter('a')->text(), $cell->filter('.muted')->text()]
                : [null, $cell->text(), $cell->filter('.muted')->count() > 0 ? $cell->filter('.muted')->text() : null]),
            'a login comment links the card of its user with the user comment under it, another stays text');
    }

    private function order(?string $payer): Payment
    {
        $payment = self::service(PaymentService::class)->order(
            [['name' => 'Hosting', 'quantity' => 1, 'price' => '250.00']],
            BankTransferService::METHOD,
            'Hosting',
            '79990000000',
            null,
            self::BACK,
            $payer,
        );

        return $payment instanceof Payment ? $payment : self::fail(self::phrase($payment->reason));
    }

    /** @return list<string> */
    private static function comments(Crawler $listing): array
    {
        return self::firstCells($listing);
    }
}
