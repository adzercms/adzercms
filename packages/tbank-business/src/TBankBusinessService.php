<?php

declare(strict_types=1);

namespace AdzerCMS\TBankBusiness;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\BankService;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class TBankBusinessService implements BankService, Guided
{
    public const TOKEN = 'bank.tbankbusiness.token';
    public const LIMIT = 5000;

    private const API_HOST = 'https://business.tbank.ru';
    private const STATEMENT = '/openapi/api/v1/statement';
    private const POSTED = 'Transaction';
    private const CREDIT = 'Credit';
    private const RUBLES = '643';
    private const MOMENT = 'Y-m-d\TH:i:s\Z';
    private const OK = 200;
    private const TIMEOUT = 30;

    public function __construct(
        private HttpClientInterface $httpClient,
        private Settings $settings,
    ) {
    }

    public function settingFields(): array
    {
        return [new Field(self::TOKEN, t('tbankbusiness.token'), Type::Secret, true)];
    }

    public function guide(): array
    {
        return [t('tbankbusiness.guide.issue'), t('tbankbusiness.guide.ip'), t('tbankbusiness.guide.scope'), t('tbankbusiness.guide.token')];
    }

    public function ready(): bool
    {
        return '' !== $this->settings->get(self::TOKEN);
    }

    public function facts(): array
    {
        return [];
    }

    public function maintain(\DateTimeImmutable $now): void
    {
    }

    public function inflows(string $account, \DateTimeImmutable $day, bool $today): array
    {
        $utc = new \DateTimeZone('UTC');
        $query = [
            'accountNumber' => $account,
            'from' => $day->setTimezone($utc)->format(self::MOMENT),
            'to' => $day->modify('+1 day')->setTimezone($utc)->format(self::MOMENT),
            'operationStatus' => self::POSTED,
            'limit' => self::LIMIT,
        ];
        $inflows = [];

        do {
            $answer = $this->statement($query);
            $operations = \is_array($answer['operations'] ?? null) ? $answer['operations'] : [];

            foreach ($operations as $row) {
                $inflow = \is_array($row) ? self::inflow($account, $day, $row) : null;

                if (null !== $inflow) {
                    $inflows[] = $inflow;
                }
            }

            $query['cursor'] = \is_string($answer['nextCursor'] ?? null) ? $answer['nextCursor'] : '';
        } while ('' !== $query['cursor'] && \count($operations) >= self::LIMIT);

        return $inflows;
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return array<string, mixed>
     */
    private function statement(array $query): array
    {
        try {
            $response = $this->httpClient->request('GET', self::API_HOST.self::STATEMENT, [
                'headers' => ['Authorization' => 'Bearer '.$this->settings->get(self::TOKEN)],
                'query' => $query,
                'timeout' => self::TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            $body = '' === $response->getContent(false) ? [] : $response->toArray(false);
        } catch (ExceptionInterface $failure) {
            throw new BankFailed(t('invoices.bank.unreachable', ['cause' => $failure->getMessage()]), $failure);
        }

        if (self::OK !== $status) {
            $cause = \is_string($body['errorMessage'] ?? null) && '' !== $body['errorMessage'] ? $body['errorMessage'] : (string) $status;

            throw new BankFailed(t('invoices.bank.no_statement', ['cause' => $cause]));
        }

        return $body;
    }

    /** @param array<mixed> $row */
    private static function inflow(string $account, \DateTimeImmutable $day, array $row): ?BankInflow
    {
        $uid = $row['operationId'] ?? null;
        $amount = $row['accountAmount'] ?? null;

        if (self::CREDIT !== ($row['typeOfOperation'] ?? null) || self::RUBLES !== ($row['accountCurrencyDigitalCode'] ?? null)
            || !\is_string($uid) || '' === $uid || !(\is_int($amount) || \is_float($amount))) {
            return null;
        }

        $payer = \is_array($row['counterParty'] ?? null) ? $row['counterParty'] : [];

        return BankInflow::read($uid, $account, $day, Money::fromFloat((float) $amount), $payer['inn'] ?? null, $payer['name'] ?? null, $row['payPurpose'] ?? null);
    }
}
