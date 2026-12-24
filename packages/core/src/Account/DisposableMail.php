<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Core\Module\Snapshot;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class DisposableMail
{
    public const DOMAINS = 'https://cdn.jsdelivr.net/gh/disposable/disposable-email-domains@master/domains.txt';
    public const SUFFIXES = 'https://publicsuffix.org/list/public_suffix_list.dat';

    private const SNAPSHOT = 'core.disposable_mail';
    private const KEPT = 31536000;
    private const TIMEOUT = 10.0;

    public function __construct(private Snapshot $store, private HttpClientInterface $httpClient)
    {
    }

    public function covers(string $mail): bool
    {
        $domains = $this->store->read(self::SNAPSHOT)['rows']['domains'] ?? null;
        if (!\is_string($domains)) {
            return false;
        }

        $labels = explode('.', substr((string) strrchr($mail, '@'), 1));
        while (\count($labels) > 1) {
            if (str_contains($domains, "\n".implode('.', $labels)."\n")) {
                return true;
            }
            array_shift($labels);
        }

        return false;
    }

    public function refresh(): int
    {
        $domains = array_diff($this->names(self::DOMAINS), $this->names(self::SUFFIXES));
        $this->store->write(self::SNAPSHOT, ['domains' => "\n".implode("\n", $domains)."\n"], self::KEPT);

        return \count($domains);
    }

    /** @return non-empty-list<string> */
    private function names(string $url): array
    {
        $list = $this->httpClient->request('GET', $url, ['timeout' => self::TIMEOUT])->getContent();
        preg_match_all('/^(?:[a-z0-9-]+\.)+[a-z0-9-]+$/m', $list, $names);

        return [] === $names[0] ? throw new \UnexpectedValueException(\sprintf('%s carries no domain names', $url)) : $names[0];
    }
}
