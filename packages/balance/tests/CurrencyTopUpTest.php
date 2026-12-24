<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceEvent;
use AdzerCMS\Balance\BalanceSettings;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\MovementEntry;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Balance\Tests\Stand\Dollars;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Repository\PaymentRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Clock\now;

final class CurrencyTopUpTest extends SchemaTestCase
{
    use Accounts;
    use Balances;
    use Browser;
    use Configuration;
    use Delivery;
    use SplitHosts;

    private const string PAGE = self::ZONE.'/payment';

    #[Group('ACMS-BAL-0019')]
    #[Group('ACMS-BAL-0020')]
    #[Group('ACMS-BILL-0102')]
    #[Group('ACMS-SHOP-0300')]
    #[Group('ACMS-SHOP-0301')]
    #[Group('ACMS-CORE-1320')]
    #[Group('ACMS-US-0108')]
    public function testSumChosenInTheCurrencyOfTheAddressIsChargedInRublesAndCreditedAsChosen(): void
    {
        $user = $this->open('80.1234');

        $page = $this->arrive(self::PAGE);
        self::assertSame(['0', '-300'], [self::plain($page, 0), self::plain($page, 1)], 'the currency of the address goes first');
        self::assertStringContainsString(self::dollars('0'), $page->filter('.balance-display')->text());
        self::assertSame(self::phrase('balance.top_up.charge', ['sum' => Money::precise('80.12')], 'en'), $page->filter('#top-up-charge')->text());
        self::assertSame(self::phrase('balance.top_up.charge', ['sum' => Money::precise('3204.94')], 'en'), $this->arrive(self::PAGE.'/charge?amount=39.5')->text());

        $this->client->submit($this->arrive(self::PAGE)->filter('.pay button[name="method"]')->form(), ['amount' => '40']);
        $payment = self::service(PaymentRepository::class)->findOneBy([]) ?? self::fail('the order is not made');
        self::assertSame(['3204.94', self::phrase('balance.top_up.item', ['number' => 'u000001'], 'ru')], [$payment->getAmount(), $payment->getItems()[0]['name'] ?? null]);
        self::assertSame(self::dollars('40'), $this->listed(), 'an unpaid order is listed by its sum in the currency');

        self::service(Dollars::class)->rate = '90';
        self::confirm($payment, 'op-1');
        $this->holds($user, '-300.00', '40.00');

        $entry = self::service(LedgerEntryRepository::class)->findOneBy(['payment' => $payment]) ?? self::fail('the payment has no movement');
        self::assertNull(self::service(TopUps::class)->revoke($entry));
        $this->holds($user, '-300.00', '0.00');
        foreach (BalanceEvent::cases() as $event) {
            $notice = $this->em->getRepository(Notice::class)->findOneBy(['event' => $event->key()]) ?? self::fail('the user is not told');
            self::assertStringContainsString(self::phrase(Money::of('40', Dollars::CURRENCY), locale: 'ru'), $notice->getBody());
        }
    }

    #[Group('ACMS-BAL-0005')]
    #[Group('ACMS-BAL-0020')]
    #[Group('ACMS-CORE-1345')]
    #[Group('ACMS-US-0108')]
    public function testAmountsOfTheMainSiteGoByTheRateUntilTheZoneHasItsOwn(): void
    {
        $user = $this->open('80');
        self::assertSame([['7', '13', '1'], '1', '1'], $this->offered(self::PAGE));

        $this->configure([Field::key(BalanceSettings::MIN_AMOUNT, 'en') => '5', Field::key(BalanceSettings::DEFAULT_AMOUNT, 'en') => '9.5']);
        self::assertSame([['7', '13'], '10', '5'], $this->offered(self::PAGE));
        self::assertSame([['500', '1000', '50'], '400', '1'], $this->offered(self::CABINET.'/payment'), 'the main site stays in rubles');

        $this->owe($user, '20.5');
        self::assertSame([['7', '13'], '28', '5'], $this->offered(self::PAGE), 'the debt in the currency goes on top, a round hundred is for rubles only');
    }

    #[Group('ACMS-BAL-0019')]
    #[Group('ACMS-SHOP-0300')]
    #[Group('ACMS-US-0108')]
    public function testWithoutARateTheTopUpIsClosedWithTheReason(): void
    {
        $this->open(null);
        $reason = self::phrase('balance.refusal.rate', locale: 'en');

        $page = $this->arrive(self::PAGE);
        self::assertCount(0, $page->filter('form.pay'));
        self::assertStringContainsString($reason, $page->text());

        $this->post(self::PAGE, ['amount' => '40', 'method' => BankTransferService::METHOD]);
        self::assertSame($reason, self::toast($this->client->followRedirect(), 'error'));
        self::assertSame([], self::service(PaymentRepository::class)->findAll());
    }

    #[Group('ACMS-BAL-0011')]
    #[Group('ACMS-BAL-0019')]
    #[Group('ACMS-US-0082')]
    #[Group('ACMS-US-0108')]
    public function testAdministratorCorrectsTheBalanceOfAChosenCurrency(): void
    {
        $user = $this->open('80');
        self::service(Ledger::class)->record($user, EntryKind::Adjustment, '15', 'Opening balance', currency: 'EUR');
        $this->admin();
        $url = \sprintf('%s/admin/users/%d/entry', self::CABINET, $user->getId());
        self::assertSame(['RUB', Dollars::CURRENCY, 'EUR'], $this->arrive($url)->filter('[name="currency"] option')->each(static fn (Crawler $option): ?string => $option->attr('value')), 'a balance left in a former currency is corrected too');

        $entry = ['kind' => 'adjustment', 'amount' => '-15', 'comment' => 'Paid out', 'at' => now()->format(MovementEntry::MOMENT)];
        $this->post($url, ['currency' => 'GBP'] + $entry);
        self::assertSame(self::phrase('balance.refusal.currency'), self::toast($this->client->followRedirect(), 'error'));
        $this->post($url, ['currency' => 'EUR'] + $entry);

        self::assertSame(['RUB' => '-300.00'], $this->account($user)->getBalances());
    }

    private function open(?string $rate): User
    {
        $dollars = self::service(Dollars::class);
        $dollars->open = true;
        $dollars->rate = $rate;
        $this->acquire();
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en', BalanceSettings::PRESETS => '500, 1000, 50'] + self::MAIL);
        $user = $this->record('79990000010', 'buyer@example.org');
        $this->fund($user, '-300');
        $this->client->loginUser($user);

        return $user;
    }

    private function owe(User $user, string $amount): void
    {
        self::service(Ledger::class)->record($this->reread($user), EntryKind::Adjustment, '-'.$amount, 'Debt', currency: Dollars::CURRENCY);
    }

    private function holds(User $user, string $rubles, string $dollars): void
    {
        $account = $this->account($user);
        self::assertSame([$rubles, $dollars], [$account->getBalance(), $account->getBalance(Dollars::CURRENCY)]);
    }

    /** @return array{list<?string>, ?string, ?string} */
    private function offered(string $url): array
    {
        $page = $this->arrive($url);
        $amount = $page->filter('.pay input[name="amount"]');

        return [$page->filter('.amounts button')->each(static fn (Crawler $preset): ?string => $preset->attr('data-amount')), $amount->attr('value'), $amount->attr('min')];
    }

    private function listed(): string
    {
        return trim($this->arrive(self::PAGE.'?tab=history&kind=payment')->filter('#rows tr[data-record] td')->eq(4)->text());
    }

    private static function plain(Crawler $page, int $tile): string
    {
        return (string) preg_replace('/[^\d-]/u', '', str_replace('−', '-', $page->filter('#live-funding .stat-value')->eq($tile)->text()));
    }

    private static function dollars(string $amount): string
    {
        return self::phrase(Money::of($amount, Dollars::CURRENCY), locale: 'en');
    }
}
