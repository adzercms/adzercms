<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Nyholm\Psr7\Factory\Psr17Factory;
use Opotopo\SellerApi\SellerApiClient;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// ACMS-OTO-0002, ACMS-OTO-0007
final readonly class SellerClient
{
    private const TIMEOUT = 60;
    private const MILLIS = 1000;

    public function __construct(private HttpClientInterface $http, private OpotopoSettings $settings, private LocaleSwitcher $locales)
    {
    }

    public function open(): ?SellerApiClient
    {
        $config = $this->settings->config();
        if (null === $config) {
            return null;
        }

        $factory = new Psr17Factory();

        return new SellerApiClient(
            new Psr18Client($this->http->withOptions([
                'timeout' => self::TIMEOUT,
                'headers' => ['Accept-Language' => strtr($this->locales->getLocale(), '_', '-')],
            ]), $factory, $factory),
            $factory,
            $factory,
            $config,
            static fn (int $millis) => Clock::get()->sleep($millis / self::MILLIS),
        );
    }
}
