<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Ui\Back;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class BackTest extends TestCase
{
    /** @param array<string, string> $fields */
    #[Group('ACMS-UI-0024')]
    #[TestWith(['GET', [], null, '/cart?step=2'])]
    #[TestWith(['POST', [Back::FIELD => '/shop/7?variant=1'], null, '/shop/7?variant=1'])]
    #[TestWith(['POST', [Back::FIELD => 'https://alien.example'], null, '/cart?step=2'])]
    #[TestWith(['POST', [Back::FIELD => '/shop/7'], 'https://site.example/window', '/window'])]
    public function testFormReturnsToThePageItWasFirstShownOn(string $method, array $fields, ?string $current, string $page): void
    {
        $request = Request::create('/cart?step=2', $method, $fields);
        if (null !== $current) {
            $request->headers->set('HX-Current-URL', $current);
        }
        $requests = new RequestStack();
        $requests->push($request);

        self::assertStringContainsString('value="'.$page.'"', (new Back($requests))->field());
    }
}
