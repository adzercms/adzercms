<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Tests;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Text\ValueSections;
use AdzerCMS\Core\Ui\Activity;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Facsimiles;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use AdzerCMS\Organizations\SiteOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class OrganizationTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Queries;

    private const BANK = [
        'accountant' => 'Petrova P. P.',
        'bank_name' => 'Test bank',
        'bank_bik' => '044525225',
        'bank_account' => '40702810000000000009',
        'bank_correspondent' => '30101810400000000225',
    ];
    private const CONTACTS = ['phone' => '8 (800) 555-35-35', 'email' => 'Info@Operator.test', 'site' => 'https://operator.test'];
    private const SAVED_CONTACTS = ['phone' => '78005553535', 'email' => 'info@operator.test', 'site' => 'https://operator.test'];
    private const OPERATOR = '/admin/organizations/operator';

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->record('79990000010')->setComment('North 12');
        $this->admin = $this->record('79990000001')->setRole(Role::Admin);
        $this->em->flush();
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function refusals(): iterable
    {
        yield 'no name' => [['name' => ''], 'organizations.refusal.name'];
        yield 'INN of nine digits' => [['inn' => '771234567'], 'organizations.refusal.inn'];
        yield 'INN of eleven digits' => [['inn' => '77123456789'], 'organizations.refusal.inn'];
        yield 'KPP of ten digits' => [['kpp' => '7701010010'], 'organizations.refusal.kpp'];
        yield 'OGRN of fourteen digits' => [['ogrn' => '10277000000000'], 'organizations.refusal.ogrn'];
        yield 'OKVED with a three digit group' => [['okved' => '62.011'], 'organizations.refusal.okved'];
        yield 'BIK of eight digits' => [['bank_bik' => '04452522'], 'organizations.refusal.bik'];
        yield 'account of nineteen digits' => [['bank_account' => '4070281000000000000'], 'organizations.refusal.account'];
        yield 'correspondent account of twenty one digits' => [['bank_correspondent' => '301018104000000002250'], 'organizations.refusal.account'];
        yield 'phone of ten digits' => [['phone' => '800 555 35 35'], 'organizations.refusal.phone'];
        yield 'mail without a domain' => [['email' => 'info@'], 'organizations.refusal.email'];
        yield 'site without a web scheme' => [['site' => 'ftp://operator.test'], 'organizations.refusal.site'];
    }

    /** @param array<string, string> $values */
    #[DataProvider('refusals')]
    #[Group('ACMS-CORE-0113')]
    public function testRequisitesOutOfTheirFormatAreRefused(array $values, string $reason): void
    {
        $organization = new Organization();
        $values += ['name' => 'Operator LLC', 'inn' => '7701234567', 'active' => Toggle::On->value] + array_map(static fn (): string => '', Organizations::values($organization));

        $refusal = self::service(Organizations::class)->save($organization, $values) ?? self::fail('the requisites are accepted');

        self::assertSame(self::phrase($reason), self::phrase($refusal->reason));
        self::assertNull($organization->getId());
    }

    #[Group('ACMS-CORE-0113')]
    #[Group('ACMS-US-0006')]
    public function testInnIsUniqueWithinItsOwner(): void
    {
        $this->organization(null, 'Operator LLC', '7712345678');
        $this->organization($this->record('79990000020'), 'Neighbour LLC', '7712345678');
        $this->client->loginUser($this->user);

        $this->post('/organizations/mine/new', ['name' => 'Payer LLC', 'inn' => '7712 345 678', 'kpp' => '771201001', 'address' => 'Moscow, Test street 1', 'active' => Toggle::On->value]);

        self::assertResponseStatusCodeSame(204);
        $payer = self::service(OrganizationRepository::class)->sameInn($this->user, '7712345678') ?? self::fail('the INN of other owners holds the organization back');
        self::assertSame(\sprintf('/organizations/mine/%d', $payer->getId()), $this->client->getResponse()->headers->get('HX-Redirect'), 'the added organization opens its page');
        self::assertSame(['Payer LLC', '771201001', 'Moscow, Test street 1'], [$payer->getRequisites()->getName(), $payer->getRequisites()->getKpp(), $payer->getRequisites()->getAddress()]);

        $twin = $this->post('/organizations/mine/new', ['name' => 'Twin LLC', 'inn' => '7712345678', 'active' => Toggle::On->value]);
        self::assertSame(self::phrase('organizations.refusal.inn_taken'), trim($twin->filter('.flash-error')->text()));

        $this->edit(\sprintf('/organizations/mine/%d', $payer->getId()), ['name' => 'Payer JSC', 'inn' => '7712345678', 'active' => Toggle::On->value]);
        self::assertResponseStatusCodeSame(204, 'the organization keeps its own INN');
        self::assertSame('Payer JSC', $this->reread($payer)->getRequisites()->getName());
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-US-0007')]
    public function testFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $organization = $this->organization($this->user, 'Buyer LLC', '7712345678');
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $this->assertStaleFormRefused(\sprintf('/organizations/%d/%d', $this->user->getId(), $organization->getId()), static fn (string $name): array => ['name' => $name, 'inn' => '7712345678', 'active' => Toggle::On->value], 'name');
    }

    #[Group('ACMS-CORE-0115')]
    #[Group('ACMS-US-0007')]
    public function testAddressOfTheFormNamesOwnerOfOrganization(): void
    {
        $this->organization(null, 'Operator LLC', '7701234567');
        $own = $this->organization($this->user, 'Payer LLC', '7712345678');
        $foreign = $this->organization($this->record('79990000020'), 'Neighbour LLC', '7712345699');
        $id = (int) $this->user->getId();
        $this->client->loginUser($this->user);

        foreach (['/organizations/operator/new', \sprintf('/organizations/%d/new', $id)] as $form) {
            $this->client->request('GET', $form);
            self::assertResponseRedirects('/', null, $form);
        }
        $this->client->request('GET', \sprintf('/organizations/mine/%d', $own->getId()));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', \sprintf('/organizations/mine/%d', $foreign->getId()));
        self::assertResponseStatusCodeSame(404, 'the cabinet opens only own organizations');

        $this->client->loginUser($this->admin);
        $organizations = self::service(OrganizationRepository::class);
        foreach ([\sprintf('/organizations/%d', $id) => [$this->user, '7712345600'], '/organizations/operator' => [null, '7701234500']] as $address => [$owner, $inn]) {
            $this->post($address.'/new', ['name' => 'Added LLC', 'inn' => $inn, 'active' => Toggle::On->value]);
            self::assertResponseStatusCodeSame(204, $address);
            $added = $organizations->sameInn($owner, $inn) ?? self::fail('the address of the form names another owner');
            self::assertSame($address.'/'.$added->getId(), $this->client->getResponse()->headers->get('HX-Redirect'), 'the added organization opens its page at the address of its owner');
        }

        $this->client->request('GET', \sprintf('/organizations/operator/%d', $own->getId()));
        self::assertResponseStatusCodeSame(404, 'the organization opens only at the address of its owner');
    }

    #[Group('ACMS-INV-0002')]
    #[Group('ACMS-CORE-0113')]
    #[Group('ACMS-US-0007')]
    public function testBankRequisitesAndContactsStayWithOrganizationOfInstance(): void
    {
        $id = (int) $this->user->getId();
        $this->client->loginUser($this->admin);
        $instanceOnly = 'input[name="bank_account"], input[name="accountant"], input[name="phone"], input[name="email"], input[name="site"]';

        self::assertCount(0, $this->fragment(\sprintf('/organizations/%d/new', $id))->filter($instanceOnly), 'the form of an organization of the record asks no bank and no contacts');
        self::assertCount(5, $this->fragment('/organizations/operator/new')->filter($instanceOnly));

        $this->post(\sprintf('/organizations/%d/new', $id), ['name' => 'Payer LLC', 'inn' => '7712345600', 'active' => Toggle::On->value] + self::BANK + self::CONTACTS);
        $this->post('/organizations/operator/new', ['name' => 'Operator LLC', 'inn' => '7701234500', 'active' => Toggle::On->value] + self::BANK + self::CONTACTS);

        $organizations = self::service(OrganizationRepository::class);
        $kept = static fn (?Organization $organization): array => null === $organization
            ? self::fail('the organization is not saved')
            : array_intersect_key(Organizations::values($organization), self::BANK + self::CONTACTS);
        self::assertSame(array_map(static fn (): string => '', self::BANK + self::CONTACTS), $kept($organizations->sameInn($this->user, '7712345600')));
        self::assertSame(self::BANK + self::SAVED_CONTACTS, $kept($organizations->sameInn(null, '7701234500')));
    }

    #[Group('ACMS-CORE-1013')]
    public function testSectionGivesOrganizationsAddressWithActiveOrganizationOfInstance(): void
    {
        $this->organization(null, 'Retired LLC', '7701234568')->setActive(false);
        $this->organization($this->user, 'Payer LLC', '7712345678');
        $this->em->flush();
        $sections = self::service(ValueSections::class);

        self::assertSame([], $sections->section('organizations'), 'without an active organization of the instance the section is empty');

        $this->organization(null, 'ООО «Оператор»', '7701234567');
        $this->em->flush();
        self::assertSame(['list' => 'http://localhost/organizations'], $sections->section('organizations'));
    }

    #[Group('ACMS-CORE-0115')]
    #[Group('ACMS-CORE-1050')]
    #[Group('ACMS-CORE-1051')]
    #[Group('ACMS-US-0006')]
    #[Group('ACMS-US-0007')]
    public function testListingOfOwnerOpensItsOrganizations(): void
    {
        $operator = $this->organization(null, 'Operator LLC', '7701234567');
        $operator->getRequisites()->setBankName('Test bank')->setBankAccount('40702810000000000009');
        $own = $this->organization($this->user, 'Payer LLC', '7712345678');
        $own->getRequisites()->setKpp('771201001')->setAddress('Moscow, Test street 1');
        $this->organization($this->record('79990000020'), 'Neighbour LLC', '7712345699');
        $this->em->flush();
        $this->client->loginUser($this->user);

        $cabinet = $this->client->request('GET', '/organizations');
        self::assertSame([\sprintf('/organizations/mine/%d', $own->getId())], $cabinet->filter('tbody tr')->each(static fn (Crawler $row): string => (string) $row->attr('data-href')), 'the cabinet lists own organizations only');
        self::assertStringContainsString('Moscow, Test street 1', self::cell($cabinet, 'Payer LLC', self::phrase('organizations.column.name'))->text());
        self::assertStringContainsString('771201001', self::cell($cabinet, 'Payer LLC', self::phrase('organizations.column.inn'))->text());
        self::assertCount(1, $cabinet->filter('[hx-get="/organizations/mine/new"]'));
        self::assertCount(0, $this->client->request('GET', '/organizations?state='.Activity::Disabled->value)->filter('tbody tr'), 'the state filter narrows own organizations');

        $this->client->loginUser($this->admin);
        $settings = $this->client->request('GET', '/admin/settings/modules/organizations');
        self::assertSame([1, 0], [$settings->filter(\sprintf('.subnav-page form [name="value[%s]"]', SiteOperator::PHONE_MASKED))->count(), $settings->filter('tbody tr')->count()], 'the page of the module has its fields only');
        $everyone = $this->client->request('GET', '/admin/organizations');
        self::assertSame(['/admin/organizations', self::OPERATOR], $everyone->filter('.card-head + nav.tabs a')->each(static fn (Crawler $tab): string => (string) $tab->attr('href')), 'the organizations of users and of the instance are tabs of the section');
        self::assertCount(2, $everyone->filter('tbody tr'), 'the organization of the instance is on its own tab');
        $instance = $this->client->request('GET', self::OPERATOR);
        self::assertSame([\sprintf('/organizations/operator/%d', $operator->getId())], $instance->filter('tbody tr')->each(static fn (Crawler $row): string => (string) $row->attr('data-href')));
        self::assertStringContainsString('40702810000000000009', self::cell($instance, 'Operator LLC', self::phrase('organizations.column.bank'))->text(), 'the instance lists its bank with the account');
        self::assertCount(1, $instance->filter('[hx-get="/organizations/operator/new"]'));
    }

    #[Group('ACMS-US-0007')]
    public function testOperatorOrganizationsSortByFacsimile(): void
    {
        $this->organization(null, 'Bare LLC', '7701234567');
        $this->organization(null, 'Signed LLC', '7701234568')->setSignature('signature.png');
        $this->em->flush();
        $this->client->loginUser($this->admin);
        $names = fn (string $order): array => $this->client->request('GET', self::OPERATOR.'?sort=facsimile&order='.$order)
            ->filter('#rows tbody tr strong')->each(static fn (Crawler $name): string => $name->text());

        self::assertSame(['Bare LLC', 'Signed LLC'], $names('asc'), 'the facsimile column sorts by the marks present');
        self::assertSame(['Signed LLC', 'Bare LLC'], $names('desc'));
    }

    #[Group('ACMS-CORE-0115')]
    #[Group('ACMS-US-0007')]
    public function testOperatorFindsOwnerOfAnyOrganization(): void
    {
        $this->organization(null, 'Operator LLC', '7701234567');
        $other = $this->record('79990000020')->setComment('Ivanov');
        $this->organization($this->user, 'Buyer LLC', '7712345678');
        $idle = $this->organization($other, 'IE Ivanov', '771234567890')->setActive(false);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $rows = static fn (Crawler $page): array => $page->filter('#rows tbody tr')->each(static fn (Crawler $row): string => $row->text());
        $all = $rows($this->fragment('/admin/organizations'));

        self::assertCount(2, $all, 'the organization of the instance is not in the listing of users');
        self::assertStringContainsString('Ivanov', $all[1], 'the user is named with the comment');
        self::assertCount(1, $rows($this->fragment('/admin/organizations?q=771234567890')), 'the owner is found by INN');
        self::assertCount(1, $rows($this->fragment('/admin/organizations?q=Ivanov')), 'the owner is found by the comment');
        $active = $rows($this->fragment('/admin/organizations?state='.Activity::Active->value));
        self::assertCount(1, $active);
        self::assertStringContainsString('Buyer LLC', $active[0]);

        $page = \sprintf('/organizations/%d/%d', $other->getId(), $idle->getId());
        self::assertCount(1, $this->fragment('/admin/organizations')->filter(\sprintf('tr[data-href="%s"]', $page)), 'the row opens the page of the organization of its owner');
        self::assertCount(1, $this->client->request('GET', $page)->filter(\sprintf('a[href="/admin/users/%d"]', $other->getId())), 'the page leads to the owner');

        $this->edit($page, ['name' => 'IE Ivanov', 'inn' => '771234567890', 'active' => Toggle::Off->value]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($page, $this->client->getResponse()->headers->get('HX-Redirect'), 'the save stays on the page');

        $this->post($page.'/drop');
        self::assertResponseRedirects('/admin/organizations', null, 'the removal returns to the listing of all organizations');
    }

    #[Group('ACMS-UI-0026')]
    #[Group('ACMS-US-0007')]
    public function testRemovedOrganizationTakesItsFacsimileAway(): void
    {
        $operator = $this->organization(null, 'Operator LLC', '7701234567');
        $id = (int) $operator->getId();
        $page = \sprintf('/organizations/operator/%d', $id);
        $this->client->loginUser($this->admin);

        $this->post($page.'/facsimile/'.Facsimiles::STAMP, files: ['image' => $this->picture('stamp.png')]);
        self::assertResponseRedirects($page, null, 'the facsimile stays on the page');
        $stamp = self::parameter('adzercms.files_dir').'/'.Facsimiles::PLACE.'/'.($this->reread($operator)->getStamp() ?? self::fail('the stamp is not kept'));
        self::assertFileExists($stamp);
        self::assertCount(1, $this->client->followRedirect()->filter(\sprintf('form[action="%s/drop"][data-confirm]', $page)), 'the removal asks first');

        $this->post($page.'/drop');

        self::assertResponseRedirects(self::OPERATOR, null, 'the removal returns to the own organizations');
        self::assertSame(self::phrase('organizations.flash.dropped'), self::toast($this->client->followRedirect(), 'success'));
        self::assertNull(self::service(OrganizationRepository::class)->find($id));
        self::assertFileDoesNotExist($stamp, 'the facsimile leaves with its organization');
    }

    #[Group('ACMS-UI-0025')]
    #[Group('ACMS-US-0085')]
    public function testAddedOrganizationLeadsBackToTheInterruptedAction(): void
    {
        $this->organization(null, 'Operator LLC', '7701234567');
        $this->client->loginUser($this->user);

        $this->client->request('GET', '/organizations?back=/shop/cart');
        foreach (['7712345678' => '/shop/cart', '7712345699' => '/organizations'] as $inn => $page) {
            $this->post('/organizations/mine/new', ['name' => 'Payer LLC', 'inn' => (string) $inn, 'back' => '/organizations']);
            self::assertSame($page, $this->client->getResponse()->headers->get('HX-Redirect'));
        }
    }

    #[Group('ACMS-CORE-0116')]
    #[Group('ACMS-US-0006')]
    public function testRequisitesAreTypedByHandWithoutDirectory(): void
    {
        $this->organization(null, 'Operator LLC', '7701234567');
        $this->client->loginUser($this->user);

        $form = $this->fragment('/organizations/mine/new');

        self::assertCount(0, $form->filter('input[hx-post]'), 'the field asks no directory');
        self::assertCount(1, $form->filter('input[name="name"]:not([readonly])'), 'the requisites are typed by hand');
    }

    #[Group('ACMS-TEST-0034')]
    #[Group('ACMS-US-0007')]
    public function testListingOfAllOrganizationsTakesRowsByOneQuery(): void
    {
        $this->client->loginUser($this->admin);

        $this->assertListingKeepsItsQueries('/admin/organizations', function (int $from, int $to): void {
            for ($number = $from; $number <= $to; ++$number) {
                $this->organization($this->record(\sprintf('7999200%04d', $number))->setComment('Row '.$number), 'Payer '.$number, \sprintf('77100%05d', $number));
            }
        });
    }

    private function organization(?User $user, string $name, string $inn): Organization
    {
        $organization = new Organization($user);
        $organization->getRequisites()->setName($name)->setInn($inn);
        $this->em->persist($organization);
        $this->em->flush();

        return $organization;
    }
}
