<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\Push;
use AdzerCMS\Mobile\Receipts;
use AdzerCMS\Mobile\Repository\TokenRepository;
use AdzerCMS\Mobile\Tests\Fixture\Courier;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function Symfony\Component\Clock\now;

final class PushTest extends SchemaTestCase
{
    use Tokens;

    #[Group('ACMS-MOB-0007')]
    public function testMessageGoesToEveryTokenByPortionsAfterTheAnswer(): void
    {
        self::mockTime('2026-12-05 10:00:00');
        $courier = self::service(Courier::class);
        $courier->portion = 2;
        $courier->down = [Courier::PREFIX.'anna'];
        $courier->gone = [Courier::PREFIX.'gleb'];
        foreach (['anna', 'boris', 'vera', 'gleb'] as $name) {
            self::service(TokenRepository::class)->keep(Courier::PREFIX.$name, now());
        }

        self::service(Push::class)->send('Two for one', 'Till Sunday', ['section' => 'news', 'id' => 7]);
        self::assertSame([], $courier->sent, 'nothing goes before the answer');

        $kernel = self::$kernel ?? self::fail('the kernel of the run is not booted');
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->dispatch(new TerminateEvent($kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);

        $message = new Message('Two for one', 'Till Sunday', ['section' => 'news', 'id' => 7]);
        self::assertEquals([
            [[Courier::PREFIX.'anna', Courier::PREFIX.'boris'], $message],
            [[Courier::PREFIX.'vera', Courier::PREFIX.'gleb'], $message],
        ], $courier->sent, 'a failed portion does not stop the next one');
        self::assertSame([
            Courier::PREFIX.'anna' => [null, null],
            Courier::PREFIX.'boris' => [null, null],
            Courier::PREFIX.'vera' => [Courier::RECEIPT.Courier::PREFIX.'vera', '2026-12-05 10:00:00'],
        ], $this->tokens(), 'the token of a gone device is dropped, an accepted one keeps its receipt');
    }

    #[Group('ACMS-MOB-0011')]
    public function testRefusedNotificationsReachTheLogWithTheirReasons(): void
    {
        self::mockTime('2026-12-05 10:00:00');
        $tokens = self::service(TokenRepository::class);
        foreach (['anna', 'boris', 'vera'] as $name) {
            $tokens->keep(Courier::PREFIX.$name, now());
        }
        $courier = self::service(Courier::class);
        $courier->refused = [Courier::PREFIX.'anna' => 'MessageTooBig', Courier::PREFIX.'boris' => 'MessageTooBig'];
        $courier->answers = new Receipts(refusals: [Courier::RECEIPT.Courier::PREFIX.'vera' => 'InvalidCredentials']);
        $logger = new BufferingLogger();
        $push = new Push([$courier], $tokens, $logger);

        $push->send('Two for one');
        $push->release();
        self::mockTime('2026-12-05 10:15:00');
        $push->receipts();

        self::assertSame([
            ['error', 'Push notifications refused, {count}: {reason}', ['count' => 2, 'reason' => 'MessageTooBig']],
            ['error', 'Push notifications refused, {count}: {reason}', ['count' => 1, 'reason' => 'InvalidCredentials']],
        ], $logger->cleanLogs());
        self::assertSame([
            Courier::PREFIX.'anna' => [null, null],
            Courier::PREFIX.'boris' => [null, null],
            Courier::PREFIX.'vera' => [null, null],
        ], $this->tokens(), 'a refused notification keeps the token of the device');
    }
}
