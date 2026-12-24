<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Payments\OwnerPayments;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\Repository\PaymentRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class OwnerPaymentsTest extends SchemaTestCase
{
    #[Group('ACMS-PAY-0065')]
    public function testRecordWithoutPaymentsIsHeldInATransactionToo(): void
    {
        $connection = $this->em->getConnection();
        $outer = $connection->getTransactionNestingLevel();
        $payments = new OwnerPayments(self::service(PaymentService::class), self::service(PaymentRepository::class), $this->em, self::service(UrlGeneratorInterface::class));

        self::assertSame($outer + 1, $payments->held([], $connection->getTransactionNestingLevel(...)));
    }
}
