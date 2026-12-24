<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Tests\Stand\Goods;

abstract class ShopTestCase extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Goods;

    protected ?User $owner = null;

    protected function signInOwner(): void
    {
        $this->owner ??= $this->record('79990000001')->setRole(Role::Admin);
        $this->em->flush();
        $this->client->loginUser($this->owner);
    }

    protected function billed(Order $order): Payment
    {
        return $this->em->find(Payment::class, max([0, ...$order->getPaymentIds()])) ?? self::fail('the order is billed');
    }
}
