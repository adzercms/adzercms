<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Security;

use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

final class CsrfGuardTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    /** @param array<string, string> $origin */
    #[Group('ACMS-CORE-0027')]
    #[Group('ACMS-CORE-1351')]
    #[TestWith([['HTTP_SEC_FETCH_SITE' => 'same-origin'], true, 200])]
    #[TestWith([['HTTP_ORIGIN' => 'http://localhost'], true, 200])]
    #[TestWith([['HTTP_SEC_FETCH_SITE' => 'same-origin'], false, 403])]
    #[TestWith([['HTTP_SEC_FETCH_SITE' => 'cross-site'], true, 403])]
    #[TestWith([['HTTP_ORIGIN' => 'https://intruder.example'], true, 403])]
    #[TestWith([[], true, 403])]
    public function testFormIsTakenFromThePagesOfTheSiteOnly(array $origin, bool $signed, int $status): void
    {
        $token = $this->formToken(CsrfGuard::TOKEN_ID);
        $this->client->setServerParameters([]);
        $this->client->loginUser($this->record('79990000010'));

        $this->client->request('POST', '/fixture/account', $signed ? [CsrfGuard::FIELD => $token] : [], server: $origin);

        self::assertResponseStatusCodeSame($status);
    }
}
