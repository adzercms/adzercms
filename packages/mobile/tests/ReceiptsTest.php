<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mobile\Receipts;
use AdzerCMS\Mobile\Repository\TokenRepository;
use AdzerCMS\Mobile\Tests\Fixture\Courier;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;

use function Symfony\Component\Clock\now;

final class ReceiptsTest extends SchemaTestCase
{
    use Tokens;

    #[Group('ACMS-MOB-0008')]
    public function testReceiptsPastTheirTermGoToTheDeliveryModule(): void
    {
        $tokens = self::service(TokenRepository::class);
        foreach (['fresh' => '2026-12-05 09:50:00', 'answered' => '2026-12-05 09:40:00', 'gone' => '2026-12-05 09:40:00', 'silent' => '2026-12-05 09:00:00', 'expired' => '2026-12-04 09:00:00'] as $name => $moment) {
            self::mockTime($moment);
            $tokens->keep(Courier::PREFIX.$name, now());
            $tokens->sent([$this->token(Courier::PREFIX.$name) => Courier::RECEIPT.$name], now());
        }
        $tokens->keep(Courier::PREFIX.'quiet', now());
        $courier = self::service(Courier::class);
        $courier->answers = new Receipts([Courier::RECEIPT.'answered'], [Courier::RECEIPT.'gone']);
        self::mockTime('2026-12-05 10:00:00');

        $command = self::command('adzercms:mobile');
        $command->execute([]);

        self::assertSame(Command::SUCCESS, $command->getStatusCode(), $command->getDisplay());
        self::assertEqualsCanonicalizing(['answered', 'gone', 'silent', 'expired'], array_map(static fn (string $receipt): string => substr($receipt, \strlen(Courier::RECEIPT)), array_merge(...$courier->asked)));
        self::assertSame([
            Courier::PREFIX.'fresh' => [Courier::RECEIPT.'fresh', '2026-12-05 09:50:00'],
            Courier::PREFIX.'answered' => [null, null],
            Courier::PREFIX.'silent' => [Courier::RECEIPT.'silent', '2026-12-05 09:00:00'],
            Courier::PREFIX.'expired' => [null, null],
            Courier::PREFIX.'quiet' => [null, null],
        ], $this->tokens());
    }

    #[Group('ACMS-MOB-0008')]
    public function testFailedServiceLeavesReceiptsForTheNextRun(): void
    {
        self::mockTime('2026-12-05 09:00:00');
        $tokens = self::service(TokenRepository::class);
        $tokens->keep(Courier::PREFIX.'anna', now());
        $tokens->sent([$this->token(Courier::PREFIX.'anna') => Courier::RECEIPT.'anna'], now());
        self::service(Courier::class)->silent = true;
        self::mockTime('2026-12-05 10:00:00');

        $command = self::command('adzercms:mobile');
        $command->execute([]);

        self::assertSame(Command::SUCCESS, $command->getStatusCode());
        self::assertStringContainsString('the delivery service failed: the courier is silent', $command->getDisplay());
        self::assertSame([Courier::PREFIX.'anna' => [Courier::RECEIPT.'anna', '2026-12-05 09:00:00']], $this->tokens());
    }
}
