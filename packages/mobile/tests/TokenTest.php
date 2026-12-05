<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Mobile\Entity\Token;
use AdzerCMS\Mobile\Repository\TokenRepository;
use AdzerCMS\Mobile\Tests\Fixture\Courier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class TokenTest extends SchemaTestCase
{
    /** @return iterable<string, array{string, bool, int}> */
    public static function refused(): iterable
    {
        yield 'a token the delivery module does not accept' => ['pigeon:anna', true, 422];
        yield 'a token without a ready delivery module' => [Courier::PREFIX.'anna', false, 422];
        yield 'a token longer than the record' => [Courier::PREFIX.str_repeat('a', Token::LENGTH), true, 422];
        yield 'a body without a token' => ['', true, 422];
    }

    #[Group('ACMS-MOB-0006')]
    public function testTokenIsKeptOnceWithItsLastTransfer(): void
    {
        self::mockTime('2026-12-05 10:00:00');
        $this->keep(Courier::PREFIX.'anna');
        self::assertResponseStatusCodeSame(204);

        self::mockTime('2026-12-06 09:30:00');
        $this->keep(Courier::PREFIX.'anna');
        self::assertResponseStatusCodeSame(204);

        $tokens = self::service(TokenRepository::class)->findBy(['token' => Courier::PREFIX.'anna']);
        self::assertCount(1, $tokens);
        self::assertSame('2026-12-06 09:30:00', $this->reread($tokens[0])->getSeen()->format('Y-m-d H:i:s'));
    }

    #[Group('ACMS-MOB-0006')]
    #[DataProvider('refused')]
    public function testTokenOutsideTheDeliveryModuleIsRefused(string $token, bool $ready, int $status): void
    {
        self::service(Courier::class)->ready = $ready;

        $this->keep($token);

        self::assertResponseStatusCodeSame($status);
        self::assertSame(0, self::service(TokenRepository::class)->count([]));
    }

    #[Group('ACMS-MOB-0006')]
    #[Group('ACMS-UI-0140')]
    public function testTransfersOverTheLimitOfTheAddressAreRefused(): void
    {
        for ($device = 0; $device < PublicForm::LIMIT; ++$device) {
            $this->keep(Courier::PREFIX.$device);
            self::assertResponseStatusCodeSame(204);
        }

        $this->keep(Courier::PREFIX.'late');

        self::assertResponseStatusCodeSame(429);
        self::assertSame(PublicForm::LIMIT, self::service(TokenRepository::class)->count([]));
    }

    private function keep(string $token): void
    {
        $this->client->jsonRequest('POST', '/api/mobile/token', '' === $token ? [] : ['token' => $token]);
    }
}
