<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\BalanceAdjusted;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Reserve;
use AdzerCMS\Balance\Spending;
use AdzerCMS\Balance\Subject;
use AdzerCMS\Balance\Tests\Fixture\PurchaseKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\Translation\t;

final class SpendingTest extends SchemaTestCase
{
    use Accounts;
    use Balances;
    use Configuration;

    /** @var list<int> */
    private array $levels = [];

    #[Group('ACMS-BAL-0006')]
    #[Group('ACMS-BAL-0013')]
    #[Group('ACMS-BAL-0014')]
    #[Group('ACMS-BAL-0018')]
    public function testModuleSpendsOnlyWhatOthersLeaveFreeAndReturnsIt(): void
    {
        $user = $this->record('79990000010');
        $this->fund($user, '100');
        $events = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        $outer = $this->em->getConnection()->getTransactionNestingLevel();
        $events->addListener(BalanceAdjusted::class, function (): void {
            $this->levels[] = $this->em->getConnection()->getTransactionNestingLevel();
        });
        $spending = new Spending($this->em, self::service(Ledger::class), self::service(BalanceAccounts::class), $events, [new class implements Reserve {
            public function heldOf(User $user, string $currency): string
            {
                return Money::CURRENCY === $currency ? '30.00' : '0.00';
            }
        }]);

        self::assertSame('70.00', $spending->available($user));

        $refusal = $spending->spend($user, PurchaseKind::Purchase, '80', static fn (): Subject => self::fail('a refused purchase leaves no record of the module'));
        self::assertSame(self::phrase(t('balance.refusal.short', ['sum' => Money::precise('10')])), self::reason($refusal));
        self::assertCount(0, $this->levels);

        self::assertNull($spending->spend($user, PurchaseKind::Purchase, '70', static fn (): Subject => new Subject(7, 'Order 7')));
        self::assertSame('30.00', $this->account($user)->getBalance());

        $spending->refund($user, PurchaseKind::Purchase, '70', static fn (): ?Subject => null);
        self::assertSame('30.00', $this->account($user)->getBalance(), 'a purchase returned by a parallel request is not returned twice');
        $spending->refund($user, PurchaseKind::Purchase, '70', static fn (): Subject => new Subject(7, 'Refund for order 7'));
        self::assertSame('100.00', $this->account($user)->getBalance());
        self::assertSame([$outer, $outer], $this->levels, 'a purchase and its refund are announced after the commit');

        self::assertSame(self::phrase(t('balance.refusal.short', ['sum' => Money::precise('5', 'USD')])), self::reason($spending->shortage($user, '5', 'USD')), 'rubles do not pay for a purchase in dollars');
        self::service(Ledger::class)->record($user, EntryKind::Adjustment, '20', 'Opening balance', currency: 'USD');
        self::assertNull($spending->spend($user, PurchaseKind::Purchase, '5', static fn (): Subject => new Subject(6, 'Order 6'), currency: 'USD'));
        self::assertSame(['100.00', '15.00'], [$this->account($user)->getBalance(), $this->account($user)->getBalance('USD')]);
        $spending->refund($user, PurchaseKind::Purchase, '5', static fn (): Subject => new Subject(6, 'Refund for order 6'), 'USD');
        self::assertSame('20.00', $this->account($user)->getBalance('USD'));
    }
}
