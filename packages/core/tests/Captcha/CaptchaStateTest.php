<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Captcha;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Captcha\Probe;
use AdzerCMS\Core\Tests\Captcha\Fixture\Ward\WardCaptcha;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Fragments;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CaptchaStateTest extends SchemaTestCase
{
    use Configuration;

    private const PLACE = Fragment::ADMIN_SETTINGS_MODULE.'ward';

    #[Group('ACMS-CORE-1220')]
    public function testStateStandsOnSettingsPageOfActiveCaptchaWithProbeAndWidget(): void
    {
        self::assertSame([], self::service(Fragments::class)->of(self::PLACE), 'a switched off captcha has no state');

        $this->configure(WardCaptcha::enabled());
        self::service(HttpAnswers::class)->respond([
            new JsonMockResponse(['success' => false, 'error-codes' => [WardCaptcha::REFUSED]]),
            new MockResponse('', ['error' => 'network is down']),
        ]);

        [$refused] = self::service(Fragments::class)->of(self::PLACE);
        self::assertEquals(Probe::Refused->badge(), $refused['context']['probe']);
        self::assertSame(WardCaptcha::SITE, $refused['context']['captcha']['site_key'] ?? null, 'the widget shows as on the forms');
        [$silent] = self::service(Fragments::class)->of(self::PLACE);
        self::assertEquals(Probe::Silent->badge(), $silent['context']['probe']);
    }
}
