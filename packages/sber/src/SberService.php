<?php

declare(strict_types=1);

namespace AdzerCMS\Sber;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Keychain;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\BankFact;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\ConsentBank;
use AdzerCMS\Invoices\Controller\Admin\BankController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class SberService implements ConsentBank, Guided
{
    public const CLIENT_ID = 'bank.sber.client_id';
    public const CLIENT_SECRET = 'bank.sber.client_secret';
    public const CONTAINER = 'bank.sber.container';
    public const REFRESH = 'bank.sber.refresh_token';
    public const NEXT_SECRET = 'bank.sber.client_secret_next';
    public const SECRET_CHANGED = 'bank.sber.secret_changed_at';

    private const APP = 'bank.sber.app';
    private const ISSUED = 'bank.sber.issued_at';
    private const ACCESS = 'bank.sber.access_token';

    private const CONSENT_HOST = 'https://sbi.sberbank.ru:9443';
    private const API_HOST = 'https://fintech.sberbank.ru:9443';
    private const AUTHORIZE = '/ic/sso/api/v2/oauth/authorize';
    private const TOKEN = '/ic/sso/api/v2/oauth/token';
    private const CHANGE_SECRET = '/ic/sso/api/v1/change-client-secret';
    private const STATEMENT = '/fintech/api/v2/statement/transactions';
    private const INCREMENT = '/fintech/api/v2/statement/increment';
    private const SCOPE = 'openid GET_STATEMENT_ACCOUNT';
    private const ROOTS = __DIR__.'/sber-roots.crt';

    private const CREDIT = 'CREDIT';
    private const RUBLES = 'RUB';
    private const OK = 200;
    private const NO_DATA = 404;
    private const UNAUTHORIZED = 401;
    private const REJECTED = [400, 401];
    private const SECRET_DAYS = 30;
    private const SECRET_LENGTH = 40;
    private const SECRET_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';
    private const ACCESS_MARGIN = 120;
    private const TIMEOUT = 30;

    public function __construct(
        private HttpClientInterface $httpClient,
        private Settings $settings,
        private Keychain $keychain,
        private CacheInterface $cache,
        private LockFactory $locks,
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function settingFields(): array
    {
        return [
            new Field(self::CLIENT_ID, t('sber.client_id'), required: true, group: self::APP),
            new Field(self::CLIENT_SECRET, t('sber.client_secret'), Type::Secret, true, group: self::APP),
            self::container(),
        ];
    }

    public function guide(): array
    {
        return [
            t('sber.guide.connect'),
            t('sber.guide.claim'),
            t('sber.guide.activate'),
            t('sber.guide.redirect', ['url' => $this->urls->generate(BankController::CALLBACK, [], UrlGeneratorInterface::ABSOLUTE_URL)]),
            t('sber.guide.client'),
            t('sber.guide.secret'),
            t('sber.guide.certificate'),
            t('sber.guide.container'),
            t('sber.guide.consent', ['url' => $this->urls->generate(BankController::ROUTE, ['tab' => BankController::LINK], UrlGeneratorInterface::ABSOLUTE_URL)]),
        ];
    }

    public function ready(): bool
    {
        return $this->consented() && $this->configured();
    }

    public function consented(): bool
    {
        return '' !== $this->settings->get(self::REFRESH);
    }

    public function origins(): array
    {
        return [self::CONSENT_HOST];
    }

    public function consent(string $state, string $redirect): string
    {
        if (!$this->configured()) {
            throw new BankFailed(t('sber.unconfigured'));
        }

        return self::CONSENT_HOST.self::AUTHORIZE.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->settings->get(self::CLIENT_ID),
            'redirect_uri' => $redirect,
            'scope' => self::SCOPE,
            'state' => $state,
            'nonce' => bin2hex(random_bytes(16)),
        ]);
    }

    public function accept(string $code, string $redirect): void
    {
        $this->keep($this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]));
    }

    public function facts(): array
    {
        return [
            new BankFact(t('sber.issued'), self::moment('core.moment.day_time', $this->settings->moment(self::ISSUED))),
            new BankFact(t('sber.secret_changed'), self::moment('core.moment.day_time', $this->settings->moment(self::SECRET_CHANGED))),
            new BankFact(t('sber.certificate'), self::moment('core.moment.day', $this->certificateUntil())),
        ];
    }

    public function maintain(\DateTimeImmutable $now): void
    {
        $changed = $this->settings->moment(self::SECRET_CHANGED);

        if (null === $changed || $changed <= $now->modify(sprintf('-%d days', self::SECRET_DAYS))) {
            $this->renew($now);
        }
    }

    public function inflows(string $account, \DateTimeImmutable $day, bool $today): array
    {
        $inflows = [];
        $page = 1;

        do {
            $answer = $this->statement($today ? self::INCREMENT : self::STATEMENT, [
                'accountNumber' => $account,
                'statementDate' => $day->format('Y-m-d'),
                'page' => $page++,
            ]);

            foreach (\is_array($answer['transactions'] ?? null) ? $answer['transactions'] : [] as $row) {
                $inflow = \is_array($row) ? self::inflow($account, $row) : null;

                if (null !== $inflow) {
                    $inflows[] = $inflow;
                }
            }
        } while (self::more($answer));

        return $inflows;
    }

    private static function container(): Field
    {
        return new Field(self::CONTAINER, t('sber.container'), Type::Container, true);
    }

    private function configured(): bool
    {
        return '' !== $this->settings->get(self::CLIENT_ID)
            && '' !== $this->settings->get(self::CLIENT_SECRET)
            && null !== $this->keychain->client(self::container());
    }

    private function renew(\DateTimeImmutable $now): void
    {
        $fresh = self::secret();
        $this->save(self::NEXT_SECRET, $fresh, true);
        $this->em->flush();

        $access = $this->access();
        $answer = $this->call('POST', self::CHANGE_SECRET, [
            'headers' => ['Authorization' => 'Bearer '.$access],
            'body' => [
                'access_token' => $access,
                'client_id' => $this->settings->get(self::CLIENT_ID),
                'client_secret' => $this->settings->get(self::CLIENT_SECRET),
                'new_client_secret' => $fresh,
            ],
        ]);

        if (self::OK !== $answer['status']) {
            throw new BankFailed(t('sber.secret_unchanged', ['cause' => self::cause($answer['body'])]));
        }

        $this->promote($now);
    }

    private function promote(\DateTimeImmutable $now): void
    {
        $this->save(self::CLIENT_SECRET, $this->settings->get(self::NEXT_SECRET), true);
        $this->settings->clear(self::field(self::NEXT_SECRET, true));
        $this->settings->stamp(self::field(self::SECRET_CHANGED, false), $now);
        $this->em->flush();
    }

    private function access(): string
    {
        return $this->cache->get(self::ACCESS, function (ItemInterface $item): string {
            $lock = $this->locks->createLock(self::ACCESS);
            $lock->acquire(true);

            try {
                $refresh = $this->settings->get(self::REFRESH);

                if ('' === $refresh) {
                    throw new BankFailed(t('sber.no_consent'));
                }

                $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refresh], true);
                $this->keep($tokens, false);
                $item->expiresAfter(max(1, (int) ($tokens['expires_in'] ?? 0) - self::ACCESS_MARGIN));

                return (string) $tokens['access_token'];
            } finally {
                $lock->release();
            }
        });
    }

    /**
     * @param array<string, string> $form
     *
     * @return array<string, mixed>
     */
    private function token(array $form, bool $refresh = false): array
    {
        $secrets = array_filter([$this->settings->get(self::CLIENT_SECRET), $this->settings->get(self::NEXT_SECRET)]);

        foreach (array_values($secrets) as $index => $secret) {
            $answer = $this->call('POST', self::TOKEN, ['body' => $form + [
                'client_id' => $this->settings->get(self::CLIENT_ID),
                'client_secret' => $secret,
            ]]);
            $body = $answer['body'];

            if (self::OK === $answer['status'] && isset($body['access_token'], $body['refresh_token'])) {
                if (0 < $index) {
                    $this->promote(now());
                }

                return $body;
            }

            if ('invalid_client' !== ($body['error'] ?? null)) {
                if ($refresh && \in_array($answer['status'], self::REJECTED, true)) {
                    $this->settings->clear(self::field(self::REFRESH, true));
                    $this->em->flush();

                    throw new BankFailed(t('sber.consent_revoked', ['cause' => self::cause($body)]));
                }

                break;
            }
        }

        throw new BankFailed(t('sber.no_tokens', ['cause' => self::cause($body ?? [])]));
    }

    /** @param array<string, mixed> $tokens */
    private function keep(array $tokens, bool $cached = true): void
    {
        $this->save(self::REFRESH, (string) $tokens['refresh_token'], true);
        $this->settings->stamp(self::field(self::ISSUED, false), now());
        $this->em->flush();

        if ($cached) {
            $this->cache->delete(self::ACCESS);
        }
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return array<string, mixed>
     */
    private function statement(string $path, array $query): array
    {
        foreach ([false, true] as $repeat) {
            $answer = $this->call('GET', $path, [
                'headers' => ['Authorization' => 'Bearer '.$this->access()],
                'query' => $query,
            ]);

            if (self::OK === $answer['status']) {
                return $answer['body'];
            }

            if (self::NO_DATA === $answer['status']) {
                return [];
            }

            if (self::UNAUTHORIZED !== $answer['status'] || $repeat) {
                throw new BankFailed(t('invoices.bank.no_statement', ['cause' => self::cause($answer['body'])]));
            }

            $this->cache->delete(self::ACCESS);
        }

        return [];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    private function call(string $method, string $path, array $options): array
    {
        try {
            $response = $this->httpClient->request($method, self::API_HOST.$path, $options + $this->transport());
            $status = $response->getStatusCode();
            $body = '' === $response->getContent(false) ? [] : $response->toArray(false);
        } catch (ExceptionInterface $failure) {
            throw new BankFailed(t('invoices.bank.unreachable', ['cause' => $failure->getMessage()]), $failure);
        }

        return ['status' => $status, 'body' => $body];
    }

    /** @return array<string, mixed> */
    private function transport(): array
    {
        $client = $this->keychain->client(self::container()) ?? throw new BankFailed(t('sber.no_container'));

        return $client + ['cafile' => self::ROOTS, 'timeout' => self::TIMEOUT];
    }

    private function certificateUntil(): ?\DateTimeImmutable
    {
        $client = $this->keychain->client(self::container());
        $parsed = null === $client ? false : openssl_x509_parse((string) file_get_contents($client['local_cert']));

        return \is_array($parsed) && isset($parsed['validTo_time_t'])
            ? now()->setTimestamp((int) $parsed['validTo_time_t'])
            : null;
    }

    private static function moment(string $format, ?\DateTimeImmutable $at): ?TranslatableInterface
    {
        return null === $at ? null : t($format, ['at' => $at]);
    }

    private function save(string $name, string $value, bool $secret = false): void
    {
        $this->settings->save(self::field($name, $secret), $value);
    }

    private static function field(string $name, bool $secret): Field
    {
        return new Field($name, t('sber.state'), $secret ? Type::Secret : Type::Text);
    }

    private static function secret(): string
    {
        $alphabet = self::SECRET_ALPHABET;
        $secret = '';

        for ($i = 0; $i < self::SECRET_LENGTH; ++$i) {
            $secret .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
        }

        return $secret;
    }

    /** @param array<string, mixed> $row */
    private static function inflow(string $account, array $row): ?BankInflow
    {
        if (self::CREDIT !== ($row['direction'] ?? null)) {
            return null;
        }

        $amount = self::amount($row);
        $uid = $row['uuid'] ?? $row['operationId'] ?? null;
        $day = \is_string($row['operationDate'] ?? null)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($row['operationDate'], 0, 10))
            : false;

        if (null === $amount || !\is_string($uid) || '' === $uid || false === $day) {
            return null;
        }

        $transfer = \is_array($row['rurTransfer'] ?? null) ? $row['rurTransfer'] : [];

        return BankInflow::read($uid, $account, $day, $amount, $transfer['payerInn'] ?? null, $transfer['payerName'] ?? null, $row['paymentPurpose'] ?? null);
    }

    /** @param array<string, mixed> $row */
    private static function amount(array $row): ?string
    {
        $rubles = \is_array($row['amountRub'] ?? null) ? $row['amountRub'] : null;
        $amount = \is_array($row['amount'] ?? null) ? $row['amount'] : null;
        $value = $rubles['amount'] ?? (self::RUBLES === ($amount['currencyName'] ?? null) ? $amount['amount'] ?? null : null);

        return match (true) {
            \is_string($value) => Money::parse($value),
            \is_int($value), \is_float($value) => Money::fromFloat((float) $value),
            default => null,
        };
    }

    /** @param array<string, mixed> $answer */
    private static function more(array $answer): bool
    {
        foreach (\is_array($answer['_links'] ?? null) ? $answer['_links'] : [] as $link) {
            if (\is_array($link) && 'next' === ($link['rel'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $body */
    private static function cause(array $body): string
    {
        foreach (['error_description', 'message', 'cause', 'error'] as $key) {
            if (\is_string($body[$key] ?? null) && '' !== $body[$key]) {
                return $body[$key];
            }
        }

        return '-';
    }
}
