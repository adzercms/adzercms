<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class StaleGuardTest extends TestCase
{
    #[Group('ACMS-UI-0221')]
    public function testFormOfChangedRecordIsRefusedUntilItIsOpenedAgain(): void
    {
        $opened = self::opened(self::guard(), new Stored('mug/1', ['name' => 'Mug']));
        $changed = new Stored('mug/1', ['name' => 'Cup']);

        $guard = self::guard(['mug/1' => $opened]);
        self::assertNotNull($guard->refusal($changed));
        self::assertSame($opened, self::opened($guard, $changed), 'the refused form stays stale');

        self::assertNotNull(self::guard()->refusal($changed), 'a form without the field is stale');
        self::assertNotNull(self::guard(['mug/2' => $opened])->refusal(new Stored('mug/2', ['name' => 'Mug'])), 'the field of another record is not taken');
        self::assertNull(self::guard(['mug/1' => self::opened(self::guard(), $changed)])->refusal($changed));
    }

    #[Group('ACMS-UI-0221')]
    public function testSavedFormShownByTheSameAnswerIsFresh(): void
    {
        $before = new Stored('mug/1', ['name' => 'Mug']);
        $after = new Stored('mug/1', ['name' => 'Cup']);
        $guard = self::guard(['mug/1' => self::opened(self::guard(), $before)]);

        self::assertNull($guard->refusal($before));
        $guard->pass($before);

        self::assertNull(self::guard(['mug/1' => self::opened($guard, $after)])->refusal($after));
    }

    #[Group('ACMS-UI-0220')]
    public function testSaveOutsideARequestHasNoFormToCheck(): void
    {
        self::assertNull((new StaleGuard(new RequestStack(), 'secret'))->refusal(new Stored('mug/1', ['name' => 'Mug'])));
    }

    /** @param array<string, string> $sent */
    private static function guard(array $sent = []): StaleGuard
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/mugs/1', 'POST', [StaleGuard::FIELD => $sent]));

        return new StaleGuard($requests, 'secret');
    }

    private static function opened(StaleGuard $guard, Stored $stored): string
    {
        return (string) (new Crawler($guard->field($stored)))->filter(\sprintf('input[name="%s[%s]"]', StaleGuard::FIELD, $stored->record))->attr('value');
    }
}
