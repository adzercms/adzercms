<?php

declare(strict_types=1);

namespace AdzerCMS\DaData;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Organizations\DirectoryService;
use AdzerCMS\Organizations\Entity\Requisites;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class DaDataService implements DirectoryService, Guided
{
    public const TOKEN = 'token';

    private const URL = 'https://suggestions.dadata.ru/suggestions/api/4_1/rs/findById/';
    private const TIMEOUT = 10.0;

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('dadata.token'), Type::Secret, true)];
    }

    public function guide(): array
    {
        return [t('dadata.guide.signup'), t('dadata.guide.key')];
    }

    public function party(Credentials $credentials, string $inn): ?Requisites
    {
        $data = $this->ask($credentials, 'party', $inn);
        if (null === $data) {
            return null;
        }

        $name = \is_array($data['name'] ?? null) ? $data['name'] : [];
        $address = \is_array($data['address'] ?? null) ? $data['address'] : [];
        $management = \is_array($data['management'] ?? null) ? $data['management'] : [];

        return (new Requisites())
            ->setName(self::text($name['short_with_opf'] ?? null))
            ->setInn(self::text($data['inn'] ?? $inn))
            ->setKpp(self::nullable($data['kpp'] ?? null))
            ->setOgrn(self::nullable($data['ogrn'] ?? null))
            ->setOkved(self::nullable($data['okved'] ?? null))
            ->setAddress(self::nullable($address['unrestricted_value'] ?? $address['value'] ?? null))
            ->setDirector(self::nullable($management['name'] ?? $name['full'] ?? null))
            ->setDirectorPost(self::nullable($management['post'] ?? null));
    }

    public function bank(Credentials $credentials, string $bik): ?Requisites
    {
        $data = $this->ask($credentials, 'bank', $bik);
        if (null === $data) {
            return null;
        }

        $name = \is_array($data['name'] ?? null) ? $data['name'] : [];

        return (new Requisites())
            ->setBankName(self::text($name['payment'] ?? $name['short'] ?? null))
            ->setBankBik(self::text($data['bic'] ?? $bik))
            ->setBankCorrespondent(self::nullable($data['correspondent_account'] ?? null));
    }

    /** @return array<mixed>|null */
    private function ask(Credentials $credentials, string $kind, string $query): ?array
    {
        try {
            $response = $this->http->request('POST', self::URL.$kind, [
                'headers' => ['Authorization' => 'Token '.$credentials->get(self::TOKEN)],
                'json' => ['query' => $query],
                'timeout' => self::TIMEOUT,
            ]);
            if ($response->getStatusCode() >= 400) {
                return null;
            }
            $data = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface) {
            return null;
        }

        $found = \is_array($data) && \is_array($data['suggestions'] ?? null) && \is_array($data['suggestions'][0] ?? null)
            ? ($data['suggestions'][0]['data'] ?? null)
            : null;

        return \is_array($found) ? $found : null;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? trim($value) : '';
    }

    private static function nullable(mixed $value): ?string
    {
        $value = self::text($value);

        return '' === $value ? null : $value;
    }
}
