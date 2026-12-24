<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Tests;

use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Leads\Bill;
use AdzerCMS\Leads\Controller\PaymentController;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Handling;
use AdzerCMS\Leads\LeadRows;
use AdzerCMS\Leads\LeadsEvent;
use AdzerCMS\Leads\Repository\StageRepository;
use AdzerCMS\Leads\Slice;
use AdzerCMS\Leads\StageGroup;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\ClosingRepository;
use AdzerCMS\Payments\Tests\Fixture\Till;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

/** @phpstan-import-type Item from Payment */
final class LeadPaymentTest extends LeadsTestCase
{
    use Configuration;
    use Delivery;

    private const ISSUE = 'form[action$="/bill"]';

    private Till $till;

    protected function setUp(): void
    {
        parent::setUp();
        $this->till = self::service(Till::class);
        $this->till->ready = true;
    }

    #[Group('ACMS-LEAD-0025')]
    #[Group('ACMS-LEAD-0026')]
    #[Group('ACMS-LEAD-0027')]
    #[Group('ACMS-LEAD-0031')]
    #[Group('ACMS-LEAD-0032')]
    #[Group('ACMS-US-0094')]
    public function testOperatorIssuesPaymentAndClientPaysByItsLink(): void
    {
        $this->configure(self::MAIL);
        $this->operator->setEmail('admin@site.test');
        $lead = $this->priced('5000');
        $page = $this->issued($lead);

        $sum = self::phrase(Money::rubles('5000'));
        $link = $page->filter('#lead-payment-address');
        self::assertSame(trim($link->text()), $link->attr('href'));
        $address = (string) $link->attr('href');
        $offer = $this->arrive($address);
        self::assertSame(['Стрижка', self::phrase('leads.payment.sum', ['sum' => $sum])], [trim($offer->filter('h1')->text()), trim($offer->filter('.pay h2')->text())]);
        $methods = $offer->filter('form button[name="'.PaymentController::METHOD.'"]');
        self::assertSame(['Card', 'SBP'], $methods->each(static fn (Crawler $button): string => trim($button->text())));

        $this->client->submit($methods->last()->form());
        $payment = $this->billed($lead);
        self::assertResponseRedirects('/payment/'.$payment->getNumber(), 303);
        self::assertSame(['sbp', $address, '79990000002', [['Стрижка', 1, '5000.00']]], [$payment->getMethod(), $payment->getBack(), $payment->getPhone(), self::items($payment->getItems())]);
        $this->confirm($payment);

        $paid = $this->arrive($address);
        self::assertStringContainsString(self::phrase(Bill::Paid->label()), $paid->filter('main')->text());
        self::assertCount(0, $paid->filter('button[name="'.PaymentController::METHOD.'"]'));
        $card = $this->arrive(self::LIST.'/'.$lead->getId());
        self::assertSame(self::phrase(Bill::Paid->label()), trim($card->filter('#live-lead-bill .badge')->text()));
        self::assertSame($sum, self::tile($card, self::phrase('core.moment.day_time', ['at' => $payment->getConfirmedAt()])));
        $label = self::phrase('leads.field.bill');
        self::assertSame(
            [
                [self::service(LoginNames::class)->of($this->operator), $label.': — → '.self::phrase(Bill::Awaiting->label())],
                ['—', $label.': '.self::phrase(Bill::Awaiting->label()).' → '.self::phrase(Bill::Paid->label())],
            ],
            $card->filter('.chat-message')->each(static fn (Crawler $entry): array => [trim($entry->filter('.chat-author')->text()), trim($entry->filter('.chat-text')->text())]),
        );
        $notices = self::service(NoticeRepository::class)->findBy(['event' => LeadsEvent::LeadPaid->key()]);
        self::assertSame(['admin@site.test'], array_map(static fn (Notice $notice): string => $notice->getRecipient(), $notices));
        foreach (['Стрижка', 'Анна', $sum, self::LIST.'/'.$lead->getId()] as $told) {
            self::assertStringContainsString($told, $notices[0]->getBody());
        }
        self::assertStringContainsString(self::phrase(Bill::Paid->label()), self::cell($this->fragment(self::LIST.'?'.LeadRows::SLICE.'='.Slice::Work->value), 'Анна', self::phrase('leads.field.amount'))->text());
    }

    #[Group('ACMS-LEAD-0025')]
    #[Group('ACMS-US-0094')]
    #[TestWith([true, '5000', StageGroup::Work, true])]
    #[TestWith([true, '5000', StageGroup::Done, true])]
    #[TestWith([true, '5000', StageGroup::Refused, false])]
    #[TestWith([true, '5000', StageGroup::Spam, false])]
    #[TestWith([true, null, StageGroup::Work, false])]
    #[TestWith([false, '5000', StageGroup::Work, false])]
    public function testPaymentIsIssuedForSumOfLeadInWorkOrDoneWhenAcquiringIsReady(bool $ready, ?string $amount, StageGroup $group, bool $offered): void
    {
        $this->till->ready = $ready;

        self::assertCount($offered ? 1 : 0, $this->arrive(self::LIST.'/'.$this->priced($amount, $group)->getId())->filter(self::ISSUE));
    }

    #[Group('ACMS-LEAD-0025')]
    #[Group('ACMS-US-0094')]
    public function testSumBelowFloorOfAcquiringIsRefused(): void
    {
        $this->till->floor = '10';
        $lead = $this->priced('9.99');

        self::assertSame(self::phrase('leads.refusal.floor', ['floor' => Money::precise('10')]), self::toast($this->issued($lead), 'error'));
        self::assertNull($this->reread($lead)->getBill());
    }

    #[Group('ACMS-LEAD-0027')]
    #[Group('ACMS-PAY-0066')]
    #[Group('ACMS-US-0094')]
    public function testLinkKeepsPendingPaymentAndTakesNewOneForAnotherMethodOrSum(): void
    {
        $lead = $this->priced('5000');
        $address = $this->address($lead);
        $first = $this->chosen($lead, $address, 'card');
        self::assertSame($first->getNumber(), $this->chosen($lead, $address, 'card')->getNumber());

        $other = $this->chosen($lead, $address, 'sbp');
        self::assertSame([PaymentStatus::Cancelled, PaymentStatus::Pending], [$this->reread($first)->getStatus(), $this->reread($other)->getStatus()]);

        $this->handle($lead, StageGroup::Work, '4500');
        self::assertSame(PaymentStatus::Cancelled, $this->reread($other)->getStatus());
        self::assertSame($address, $this->address($lead));
        self::assertSame('4500.00', $this->chosen($lead, $address, 'sbp')->getAmount());
    }

    #[Group('ACMS-LEAD-0026')]
    #[Group('ACMS-LEAD-0028')]
    #[Group('ACMS-US-0094')]
    #[TestWith([StageGroup::Refused, '5000'])]
    #[TestWith([StageGroup::Spam, '5000'])]
    #[TestWith([null, ''])]
    public function testRefusedLeadAndLeadWithoutSumCloseTheLinkUntilNextIssue(?StageGroup $group, string $amount): void
    {
        $lead = $this->priced('5000');
        $address = $this->address($lead);
        $payment = $this->chosen($lead, $address, 'card');

        null === $group ? $this->handle($lead, StageGroup::Work, $amount) : $this->close($lead, $group);

        self::assertSame([null, PaymentStatus::Cancelled], [$this->reread($lead)->getBill(), $this->reread($payment)->getStatus()]);
        $this->client->request('GET', $address);
        self::assertResponseStatusCodeSame(404);

        $this->handle($lead, StageGroup::Work, '5000');
        self::assertSame($address, $this->address($lead));
    }

    #[Group('ACMS-LEAD-0028')]
    #[Group('ACMS-PAY-0067')]
    #[Group('ACMS-US-0094')]
    #[TestWith([false, 'success', 'leads.flash.refunding', PaymentStatus::Refunding, Bill::Refunded])]
    #[TestWith([true, 'warning', 'leads.flash.return_money', PaymentStatus::Confirmed, Bill::Paid])]
    public function testRefusalOfPaidLeadReturnsMoneyOrRemindsOfIt(bool $manual, string $kind, string $message, PaymentStatus $money, Bill $bill): void
    {
        $this->till->manual = $manual;
        $lead = $this->priced('5000');
        $payment = $this->chosen($lead, $this->address($lead), 'card');
        $this->confirm($payment);

        $this->close($lead, StageGroup::Refused);

        self::assertContains(self::phrase($message, ['sum' => Money::precise('5000')]), $this->arrive(self::LIST)->filter('.toast-'.$kind)->each(static fn (Crawler $toast): string => trim($toast->text())));
        self::assertSame([$bill, $money], [$this->reread($lead)->getBill(), $this->reread($payment)->getStatus()]);
    }

    #[Group('ACMS-PAY-0065')]
    #[Group('ACMS-LEAD-0027')]
    #[TestWith([false, PaymentStatus::Refunding, Bill::Refunded])]
    #[TestWith([true, PaymentStatus::Confirmed, Bill::Paid])]
    public function testPaymentConfirmedAfterRefusalIsReturnedOrPaysTheLead(bool $manual, PaymentStatus $money, Bill $bill): void
    {
        $this->till->manual = $manual;
        $lead = $this->priced('5000');
        $payment = $this->chosen($lead, $this->address($lead), 'card');
        $this->close($lead, StageGroup::Refused);

        $this->confirm($payment);

        self::assertSame([$bill, $money], [$this->reread($lead)->getBill(), $this->reread($payment)->getStatus()]);
    }

    #[Group('ACMS-LEAD-0030')]
    #[Group('ACMS-US-0094')]
    public function testPaidLeadKeepsItsSumAndLeadWithPaymentIsNotDropped(): void
    {
        $lead = $this->priced('5000');
        $payment = $this->chosen($lead, $this->address($lead), 'card');
        $page = self::LIST.'/'.$lead->getId();

        self::assertCount(0, $this->arrive($page)->filter('form[action$="/drop"]'));
        $this->post($page.'/drop');
        self::assertSame(self::phrase('leads.refusal.drop'), self::toast($this->client->followRedirect(), 'error'));

        $this->confirm($payment);
        $this->handle($lead, StageGroup::Work, '1');
        $kept = $this->reread($lead);
        self::assertSame(['5000.00', Bill::Paid], [$kept->getAmount(), $kept->getBill()]);
    }

    #[Group('ACMS-LEAD-0029')]
    #[Group('ACMS-PAY-0060')]
    public function testDoneLeadClosesAdvanceAndItsOwnPaymentIsHandedOverAtOnce(): void
    {
        $lead = $this->priced('5000');
        $payment = $this->chosen($lead, $this->address($lead), 'card')->markAdvance(true);
        $this->em->flush();
        $this->confirm($payment);
        $closings = static fn (): array => array_map(static fn (Closing $closing): array => [$closing->getAmount(), self::items($closing->getItems())], self::service(ClosingRepository::class)->findAll());
        self::assertSame([], $closings());

        $this->close($lead, StageGroup::Done);
        self::assertSame([['5000.00', [['Стрижка', 1, '5000.00']]]], $closings());

        $this->handle($lead, StageGroup::Work, '5000');
        self::assertSame([], $closings());

        $done = $this->priced('700', StageGroup::Done);
        self::assertTrue($this->chosen($done, $this->address($done), 'card')->isSettled());
    }

    #[Group('ACMS-PAY-0049')]
    #[Group('ACMS-LEAD-0032')]
    public function testRevokedConfirmationReturnsLeadToAwaitingPayment(): void
    {
        $this->till->manual = true;
        $lead = $this->priced('5000');
        $payment = $this->chosen($lead, $this->address($lead), 'card');
        $this->confirm($payment);

        self::assertTrue(self::service(PaymentService::class)->revoke($payment));

        self::assertSame(Bill::Awaiting, $this->reread($lead)->getBill());
    }

    /**
     * @param list<Item> $items
     *
     * @return list<array{string, int, string}>
     */
    private static function items(array $items): array
    {
        return array_map(static fn (array $item): array => [$item['name'], $item['quantity'], $item['price']], $items);
    }

    private function priced(?string $amount, StageGroup $group = StageGroup::Work): Lead
    {
        $lead = $this->lead($group, 'Анна', '79990000002', topic: 'Стрижка');
        $lead->price(Money::parse($amount));
        $this->em->flush();

        return $lead;
    }

    private function issued(Lead $lead): Crawler
    {
        $this->client->submit($this->arrive(self::LIST.'/'.$lead->getId())->filter(self::ISSUE)->form());

        return $this->client->followRedirect();
    }

    private function address(Lead $lead): string
    {
        if (null === $this->reread($lead)->getBill()) {
            $this->issued($lead);
        }

        return (string) $this->arrive(self::LIST.'/'.$lead->getId())->filter('#lead-payment-address')->attr('href');
    }

    private function chosen(Lead $lead, string $address, string $method): Payment
    {
        $this->client->submit($this->arrive($address)->filter('button[name="'.PaymentController::METHOD.'"][value="'.$method.'"]')->form());

        return $this->billed($lead);
    }

    private function billed(Lead $lead): Payment
    {
        return $this->em->find(Payment::class, max([0, ...$this->reread($lead)->getPaymentIds()])) ?? self::fail('the lead is billed');
    }

    private function confirm(Payment $payment): void
    {
        self::service(PaymentService::class)->conclude(new PaymentCallback($payment->getNumber(), PaymentStatus::Confirmed));
    }

    private function handle(Lead $lead, StageGroup $group, string $amount): void
    {
        $this->edit(self::LIST.'/'.$lead->getId(), [Handling::STAGE => self::service(StageRepository::class)->first($group)->getId(), Handling::AMOUNT => $amount]);
        self::assertResponseRedirects();
    }

    private function close(Lead $lead, StageGroup $group): void
    {
        $this->edit(self::LIST.'/'.$lead->getId().'/close', [Handling::STAGE => self::service(StageRepository::class)->first($group)->getId(), Handling::REASON => 'Передумал']);
        self::assertSame($group, $this->reread($lead)->getStage()->getGroup());
    }
}
