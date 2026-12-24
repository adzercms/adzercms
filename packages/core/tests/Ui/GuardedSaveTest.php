<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

use function Symfony\Component\Translation\t;

final class GuardedSaveTest extends SchemaTestCase
{
    private const string RECORD = 'user/1';

    #[Group('ACMS-UI-0220')]
    #[Group('ACMS-UI-0221')]
    #[DataProvider('outcomes')]
    public function testRefusedSaveKeepsNothingAndLeavesTheFormAsItWasOpened(mixed $outcome, bool $saved): void
    {
        $user = (new User())->setNote('Before');
        $this->em->persist($user);
        $this->em->flush();
        $stored = static fn (): Stored => new Stored(self::RECORD, [$user->getNote()]);
        $requests = new RequestStack();
        $guard = new StaleGuard($requests, 'secret');
        $opened = self::opened($guard, $stored());
        $requests->push(Request::create('/', 'POST', [StaleGuard::FIELD => [self::RECORD => $opened]]));

        self::assertSame($outcome, (new GuardedSave($this->em, $guard, new LockFactory(new InMemoryStore())))->record($user, $stored, static function () use ($user, $outcome): mixed {
            $user->setNote('After');

            return $outcome;
        }));

        self::assertSame(!$saved, $opened === self::opened($guard, $stored()));
        self::assertSame($saved ? 'After' : 'Before', $this->reread($user)->getNote());
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function outcomes(): iterable
    {
        $refusal = new Refusal(t('core.form.stale'));
        yield 'nothing' => [null, true];
        yield 'no refusals' => [[], true];
        yield 'refusal' => [$refusal, false];
        yield 'refusal of a field' => [['name' => $refusal], false];
        yield 'refusal of a section' => [[['section' => ['name' => $refusal]], []], false];
    }

    private static function opened(StaleGuard $guard, Stored $stored): string
    {
        return (string) (new Crawler($guard->field($stored)))->filter('input')->attr('value');
    }
}
