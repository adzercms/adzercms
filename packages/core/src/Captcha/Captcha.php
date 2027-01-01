<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Captcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Module\Switches;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Captcha implements ContentSource
{
    public const ONLOAD = 'adzercmsCaptcha';
    public const PROBE = 'probe';
    private const TIMEOUT = 10.0;

    public function __construct(private Switches $switches, private HttpClientInterface $http)
    {
    }

    public function sources(Request $request): array
    {
        $active = $this->switches->first(CaptchaService::class);
        if (null === $active) {
            return [];
        }
        $origins = $active[0]->origins();

        return [self::SCRIPT => $origins, self::CONNECT => $origins, self::FRAME => $origins, self::STYLE => $origins];
    }

    /** @return array{api: string, js: string, onload: string, site_key: string, sizes: non-empty-list<Size>}|array{} */
    public function widget(): array
    {
        $active = $this->switches->first(CaptchaService::class);
        if (null === $active) {
            return [];
        }
        [$service, $credentials] = $active;

        return ['api' => $service->api(), 'js' => $service->script(self::ONLOAD), 'onload' => self::ONLOAD, 'site_key' => $credentials->get(Key::Site->value), 'sizes' => $service->sizes()];
    }

    public function passed(Request $request): bool
    {
        $active = $this->switches->first(CaptchaService::class);
        if (null === $active) {
            return true;
        }
        [$service, $credentials] = $active;
        $token = trim((string) $request->request->get($service->field()));
        if ('' === $token) {
            return false;
        }
        $answer = $this->answer($service, $credentials, $token, (string) $request->getClientIp());

        return null !== $answer && $service->accepted($answer[1]);
    }

    public function probe(): ?Probe
    {
        $active = $this->switches->first(CaptchaService::class);
        if (null === $active) {
            return null;
        }
        [$service, $credentials] = $active;
        $answer = $this->answer($service, $credentials, self::PROBE, '');
        if (null === $answer) {
            return Probe::Silent;
        }
        [$status, $body] = $answer;

        return $service->accepted($body) ? Probe::Open : match ($service->secretRefused($status, $body)) {
            true => Probe::Refused,
            false => Probe::Accepted,
            null => null,
        };
    }

    /** @return array{int, array<mixed>}|null */
    private function answer(CaptchaService $service, Credentials $credentials, string $token, string $ip): ?array
    {
        try {
            $response = $this->http->request('POST', $service->verifier(), [
                'body' => ['secret' => $credentials->get(Key::Secret->value)] + $service->payload($token, $ip),
                'timeout' => self::TIMEOUT,
            ]);

            return [$response->getStatusCode(), $response->toArray(false)];
        } catch (ExceptionInterface) {
            return null;
        }
    }
}
