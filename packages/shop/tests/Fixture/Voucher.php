<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Payment\Cancellation;
use AdzerCMS\Shop\Payment\PaymentChoice;
use AdzerCMS\Shop\Payment\PaymentWay;
use AdzerCMS\Shop\Payment\Pledge;
use AdzerCMS\Shop\Payment\Purchase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final class Voucher implements PaymentWay
{
    public const KEY = 'voucher';
    public const LABEL = 'By a voucher';
    public const GUEST = 'Sign in to pay by a voucher';
    public const REMINDER = 'Return the voucher to the buyer';
    public const CODE = 'GIFT';
    public const DEADLINE = '2030-01-15 12:00';

    public bool $ready = false;
    public ?Refusal $late = null;

    /** @var list<int|null> */
    public array $cancelled = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new StaticMessage(self::LABEL);
    }

    public function prepaid(): bool
    {
        return true;
    }

    public function choices(Purchase $purchase): array|Refusal
    {
        return match (true) {
            !$this->ready => [],
            null === $purchase->buyer => new Refusal(new StaticMessage(self::GUEST), 'cabinet_login', ['back' => '/shop/cart']),
            default => [new PaymentChoice($this->label(), template: '@Theme/_filter_field.html.twig', context: [
                'filter' => Filter::text(self::KEY.'[code]', new StaticMessage('Code')),
                'value' => $purchase->input(self::KEY)['code'] ?? '',
            ])],
        };
    }

    public function pledge(Purchase $purchase, ?string $option): Pledge
    {
        return self::CODE === ($purchase->input(self::KEY)['code'] ?? '')
            ? Pledge::of(function (Order $order, \Closure $write): ?Refusal {
                if (null === $this->late) {
                    $this->em->wrapInTransaction(static function () use ($order, $write): void {
                        $write();
                        $order->waitUntil(new \DateTimeImmutable(self::DEADLINE));
                    });
                }

                return $this->late;
            })
            : Pledge::mistyped(['code' => new Refusal(new StaticMessage('Unknown code'))]);
    }

    public function cancel(Order $order, \Closure $write): Cancellation
    {
        $this->cancelled[] = $order->getId();
        $write();

        return new Cancellation(reminder: $order->isPaid() ? new StaticMessage(self::REMINDER) : null);
    }
}
