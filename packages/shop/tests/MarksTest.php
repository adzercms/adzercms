<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Place\Marks;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Translation\StaticMessage;
use Twig\Environment;

final class MarksTest extends ShopTestCase
{
    private const string PAGE = '/shop/category/5';

    #[Group('ACMS-SHOP-0227')]
    public function testButtonAsksForTheOppositeStateAndNamesItsList(): void
    {
        $mug = $this->product($this->category('Кружки'), 'Кружка', '300');
        $this->asked(false);

        foreach ([[false, '1', 'false'], [true, '0', 'true']] as [$marked, $asked, $pressed]) {
            $form = (new Crawler(self::service(Environment::class, 'twig')->render('@Shop/_mark.html.twig', [
                'product' => $mug, 'marked' => $marked, 'action' => '/wishes/7', 'list' => '/wishes', 'glyph' => 'heart', 'label' => 'Желания: Кружка',
            ])))->filter('form');
            self::assertSame([['/wishes/7', '/wishes', (string) $mug->getId()]], $form->extract(['action', 'data-mark', 'data-product']));
            self::assertSame([$asked], $form->filter('input[name="'.Marks::FIELD.'"]')->extract(['value']));
            self::assertSame([[$pressed, 'Желания: Кружка']], $form->filter('button')->extract(['aria-pressed', 'aria-label']));
        }
    }

    #[Group('ACMS-SHOP-0231')]
    public function testScriptGetsTheListTheReasonOrTheSignInAndFormReturnsToItsPage(): void
    {
        $marks = self::service(Marks::class);
        $refusal = new Refusal(new StaticMessage('Не больше двух'));

        $scripted = $this->asked(true);
        self::assertTrue(Marks::asked($scripted));
        self::assertSame([200, [7, 9]], self::told($marks->marked($scripted, [7, 9])));
        self::assertSame([422, ['refusal' => 'Не больше двух']], self::told($marks->refused($scripted, $refusal)));
        self::assertSame([401, ['login' => '/login?back='.self::PAGE]], self::told($marks->guest($scripted)));

        $plain = $this->asked(false);
        self::assertSame(self::PAGE, $marks->marked($plain, [7])->headers->get('Location'));
        self::assertSame(self::PAGE, $marks->refused($plain, $refusal)->headers->get('Location'));
        self::assertSame('/login?back='.self::PAGE, $marks->guest($plain)->headers->get('Location'));
        $session = $plain->getSession();
        self::assertInstanceOf(Session::class, $session);
        self::assertEquals(['error' => [$refusal->reason]], $session->getFlashBag()->all(), 'only the refusal of a plain form leaves a message');
    }

    private function asked(bool $scripted): Request
    {
        $request = Request::create('/wishes/7', 'POST', [Marks::FIELD => '1', 'back' => self::PAGE], server: $scripted ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []);
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::service(RequestStack::class)->push($request);

        return $request;
    }

    /** @return array{int, mixed} */
    private static function told(Response $response): array
    {
        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)];
    }
}
