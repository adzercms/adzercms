<?php

declare(strict_types=1);

namespace AdzerCMS\DaData\Tests;

use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\DaData\DaDataService;
use AdzerCMS\Organizations\Directory;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class DaDataTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const SETTINGS = 'directory.dadata.';
    private const URL = 'https://suggestions.dadata.ru/suggestions/api/4_1/rs/findById/';
    private const PARTY = ['suggestions' => [[
        'value' => 'ООО «СПРАВОЧНИК»',
        'unrestricted_value' => 'ООО «СПРАВОЧНИК»',
        'data' => [
            'kpp' => '771201001',
            'management' => ['name' => 'Иванов Иван Иванович', 'post' => 'ГЕНЕРАЛЬНЫЙ ДИРЕКТОР', 'disqualified' => null],
            'type' => 'LEGAL',
            'name' => ['full_with_opf' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ «СПРАВОЧНИК»', 'short_with_opf' => 'ООО «СПРАВОЧНИК»', 'full' => 'СПРАВОЧНИК', 'short' => 'СПРАВОЧНИК'],
            'inn' => '7712345678',
            'ogrn' => '1027700000000',
            'okved' => '62.01',
            'address' => ['value' => 'г Москва, ул Тестовая, д 1', 'unrestricted_value' => '101000, г Москва, ул Тестовая, д 1', 'data' => []],
        ],
    ]]];
    private const ENTREPRENEUR = ['suggestions' => [[
        'value' => 'ИП Петров Пётр Петрович',
        'data' => [
            'management' => null,
            'type' => 'INDIVIDUAL',
            'name' => ['full_with_opf' => 'Индивидуальный предприниматель Петров Пётр Петрович', 'short_with_opf' => 'ИП Петров Пётр Петрович', 'full' => 'Петров Пётр Петрович', 'short' => null],
            'inn' => '771234567890',
            'ogrn' => '304770000000000',
            'address' => ['value' => 'г Москва', 'unrestricted_value' => 'г Москва', 'data' => []],
        ],
    ]]];
    private const BANK = ['suggestions' => [[
        'value' => 'ПАО СБЕРБАНК',
        'data' => [
            'name' => ['payment' => 'ПАО СБЕРБАНК', 'full' => null, 'short' => 'СБЕРБАНК РОССИИ'],
            'bic' => '044525225',
            'swift' => 'SABRRUMM',
            'correspondent_account' => '30101810400000000225',
        ],
    ]]];

    /** @var list<array{string, string, string}> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $answers = ['7712345678' => self::PARTY, '771234567890' => self::ENTREPRENEUR, '044525225' => self::BANK];
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options) use ($answers): JsonMockResponse {
            $query = json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true);
            $query = \is_array($query) && \is_string($query['query'] ?? null) ? $query['query'] : '';
            $this->asked[] = [$method.' '.$url, implode("\n", \is_array($options['headers'] ?? null) ? $options['headers'] : []), $query];

            return match ($query) {
                '7700000000' => new JsonMockResponse(['family' => 'CLIENT_ERROR', 'reason' => 'Forbidden', 'message' => 'Daily limit is exceeded'], ['http_code' => 403]),
                default => new JsonMockResponse($answers[$query] ?? ['suggestions' => []]),
            };
        });
    }

    #[Group('ACMS-CORE-0116')]
    public function testPartyFillsOnlyEmptyFieldsOfTheForm(): void
    {
        $this->enable();

        $found = self::service(Directory::class)->party('7712345678');
        $values = Organizations::hint(['name' => 'Own name', 'inn' => '7712345678', 'kpp' => '', 'director' => 'Typed director'], $found);

        self::assertSame(self::URL.'party', explode(' ', $this->asked[0][0])[1]);
        self::assertStringStartsWith('POST', $this->asked[0][0]);
        self::assertStringContainsString('Authorization: Token dadata-token', $this->asked[0][1], 'the directory knows the instance by its token');
        self::assertSame('Own name', $values['name'], 'the typed value stays');
        self::assertSame('Typed director', $values['director']);
        self::assertSame('771201001', $values['kpp'], 'the empty field takes the found value');
        self::assertSame('1027700000000', $values['ogrn']);
        self::assertSame('62.01', $values['okved']);
        self::assertSame('101000, г Москва, ул Тестовая, д 1', $values['address']);
        self::assertSame('ГЕНЕРАЛЬНЫЙ ДИРЕКТОР', $values['director_post']);
        self::assertSame('', $values['bank_bik'], 'the party brings no bank');
    }

    #[Group('ACMS-CORE-0116')]
    public function testEntrepreneurIsHeadedByHimself(): void
    {
        $this->enable();

        $found = self::service(Directory::class)->party('771234567890') ?? self::fail('the entrepreneur is not found');

        self::assertSame('ИП Петров Пётр Петрович', $found->getName());
        self::assertSame('Петров Пётр Петрович', $found->getDirector(), 'an entrepreneur without management signs himself');
        self::assertNull($found->getKpp());
    }

    #[Group('ACMS-CORE-0116')]
    public function testBankIsFoundByBik(): void
    {
        $this->enable();

        $found = self::service(Directory::class)->bank('044525225') ?? self::fail('the bank is not found');

        self::assertSame(self::URL.'bank', explode(' ', $this->asked[0][0])[1]);
        self::assertSame('ПАО СБЕРБАНК', $found->getBankName(), 'the bank is named by its name for payments');
        self::assertSame('044525225', $found->getBankBik());
        self::assertSame('30101810400000000225', $found->getBankCorrespondent());
    }

    #[Group('ACMS-CORE-0116')]
    public function testUnknownAndRefusedQueriesFindNothing(): void
    {
        $this->enable();
        $directory = self::service(Directory::class);

        self::assertNull($directory->party('7799999999'));
        self::assertNull($directory->party('7700000000'), 'the refusal of the directory leaves the fields to manual input');
        self::assertNull($directory->bank('044500000'));
    }

    #[Group('ACMS-CORE-0116')]
    public function testDirectoryWithoutTokenOrSwitchedOffAsksNothing(): void
    {
        $directory = self::service(Directory::class);

        self::assertFalse($directory->enabled());
        self::assertNull($directory->party('7712345678'));

        $this->configure([self::SETTINGS.Switches::ENABLED => '1']);

        self::assertFalse($directory->enabled(), 'the token is required');
        self::assertNull($directory->bank('044525225'));
        self::assertSame([], $this->asked);
    }

    #[Group('ACMS-CORE-0116')]
    #[Group('ACMS-US-0006')]
    public function testFormSavesOrganizationFoundByItsInn(): void
    {
        $this->enable();
        $operator = new Organization();
        $operator->getRequisites()->setName('Operator LLC')->setInn('7701234567');
        $this->em->persist($operator);
        $user = $this->record('79990000010');
        $this->client->loginUser($user);

        $form = $this->fragment('/organizations/mine/new');
        self::assertCount(1, $form->filter('input[name="inn"][hx-post="/organizations/mine/new/lookup"][hx-trigger="change"]'), 'the field asks the directory by the end of input');
        self::assertCount(0, $form->filter('input[name="name"], button[type="submit"]'), 'the cabinet saves only the found organization');

        $missing = $this->post('/organizations/mine/new/lookup', ['kind' => 'party', 'inn' => '7799999999']);
        self::assertSame(self::phrase('organizations.lookup.party'), trim($missing->filter('#organization > p.muted')->text()));
        self::assertCount(0, $missing->filter('input[name="name"]'));

        $found = $this->post('/organizations/mine/new/lookup', ['kind' => 'party', 'inn' => '7712345678']);
        self::assertSame('ООО «СПРАВОЧНИК»', $found->filter('input[name="name"][readonly]')->attr('value'));

        $this->post('/organizations/mine/new', $found->filter('form[hx-post="/organizations/mine/new"]')->form()->getValues());
        self::assertResponseStatusCodeSame(204);
        $saved = self::service(OrganizationRepository::class)->sameInn($user, '7712345678') ?? self::fail('the found organization is not saved');
        self::assertSame(['ООО «СПРАВОЧНИК»', '771201001', 'Иванов Иван Иванович'], [$saved->getRequisites()->getName(), $saved->getRequisites()->getKpp(), $saved->getRequisites()->getDirector()]);

        $this->admin();
        $bank = $this->post(\sprintf('/organizations/operator/%d/lookup', $operator->getId()), ['kind' => 'bank', 'name' => 'Operator LLC', 'inn' => '7701234567', 'bank_bik' => '044525225']);
        self::assertSame('ПАО СБЕРБАНК', $bank->filter('input[name="bank_name"]')->attr('value'), 'the bank comes by BIK');
        self::assertSame('30101810400000000225', $bank->filter('input[name="bank_correspondent"]')->attr('value'));
    }

    private function enable(): void
    {
        $this->configure([self::SETTINGS.Switches::ENABLED => '1', self::SETTINGS.DaDataService::TOKEN => 'dadata-token']);
    }
}
