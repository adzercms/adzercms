<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\JournalEntry;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Journal\Retention;
use AdzerCMS\Core\Repository\JournalEntryRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Clock\now;

final class JournalWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const LIST = '/admin/journal';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
    }

    #[Group('ACMS-CORE-1337')]
    #[Group('ACMS-CORE-1340')]
    #[Group('ACMS-CORE-1341')]
    #[Group('ACMS-US-0111')]
    public function testEditOfAnAdministratorStandsInTheListFieldByField(): void
    {
        $user = $this->record('79990000010');
        $this->edit($this->page($user), ['phone' => '79990000010', 'last_name' => 'Ivanov']);
        $this->post($this->page($user).'/password', ['password' => 'given-password']);
        $this->reread($user)->setRole(Role::Admin);
        $this->em->flush();

        $rows = $this->rows(self::LIST.'?sort=field&order=asc');

        self::assertContains([self::phrase('core.journal.user.lastName'), '—', 'Ivanov'], $rows);
        self::assertContains([self::phrase('core.journal.user.role'), self::phrase('core.role.user'), self::phrase('core.role.admin')], $rows, 'a value of a list goes by its label');
        self::assertContains([self::phrase('core.journal.user.password'), self::phrase('core.journal.concealed'), self::phrase('core.journal.concealed')], $rows, 'a password goes by a mark');
        self::assertCount(\count($rows), array_filter($rows, static fn (array $row): bool => $row[1] !== $row[2] || self::phrase('core.journal.concealed') === $row[1]), 'a field that stays the same makes no row');
    }

    #[Group('ACMS-CORE-1342')]
    #[Group('ACMS-US-0111')]
    public function testSettingGoesByTheLabelOfItsField(): void
    {
        $this->edit('/admin/settings/general', ['value' => [Retention::KEEP_DAYS => '30']]);

        $row = $this->arrive(self::LIST.'?kind=core.journal.setting')->filter('tbody tr')->text();

        self::assertStringContainsString(self::phrase('core.setting.journal_keep_days'), $row);
        self::assertStringEndsWith('30', trim($row));
    }

    #[Group('ACMS-CORE-1338')]
    #[Group('ACMS-CORE-1339')]
    #[Group('ACMS-US-0111')]
    public function testAuthorIsTheAdministratorUnderAnotherRecordTooAndOwnEditsOfAUserStayOut(): void
    {
        $user = $this->record('79990000010');
        $entries = self::service(JournalEntryRepository::class);

        $this->client->loginUser($user);
        $this->post('/profile/name', ['last_name' => 'Petrov', 'first_name' => '', 'middle_name' => '']);
        self::assertSame('Petrov', $this->reread($user)->getLastName());
        self::assertSame(0, $entries->count(['field' => 'lastName']), 'a user edits their own record');

        $this->client->loginUser($this->admin);
        $this->arrive('/?_switch_user='.$user->getId());
        $this->post('/profile/name', ['last_name' => 'Sidorov', 'first_name' => '', 'middle_name' => '']);

        self::assertSame([$this->admin->getId()], array_map(static fn (JournalEntry $entry): ?int => $entry->getUser()?->getId(), $entries->findBy(['field' => 'lastName'])));
    }

    #[Group('ACMS-CORE-1339')]
    #[Group('ACMS-CORE-1343')]
    #[Group('ACMS-US-0111')]
    public function testEntryKeepsTheNameOfARemovedAuthorUntilItsTermIsOver(): void
    {
        $this->configure([Retention::KEEP_DAYS => '30']);
        $former = $this->record('79990000012', 'former@site.test')->setRole(Role::Admin);
        $user = $this->record('79990000010');
        $this->client->loginUser($former);
        $this->edit($this->page($user), ['phone' => '79990000010', 'last_name' => 'Ivanov']);
        $name = $this->arrive(self::LIST.'?q=Ivanov')->filter('tbody td')->eq(1)->text();

        $this->em->getConnection()->delete('users', ['id' => $former->getId()]);
        $this->client->loginUser($this->admin);
        self::assertSame($name, $this->arrive(self::LIST.'?q=Ivanov')->filter('tbody td')->eq(1)->text());

        $this->em->getConnection()->executeStatement('UPDATE journal_entry SET created_at = :at', ['at' => now()->modify('-31 days')->format('Y-m-d H:i:s')]);
        $sweep = self::command('adzercms:sweep');
        $sweep->execute([]);
        self::assertSame(0, self::service(JournalEntryRepository::class)->count([]));
    }

    private function page(User $user): string
    {
        return '/admin/users/'.$user->getId();
    }

    /** @return list<array{string, string, string}> */
    private function rows(string $url): array
    {
        return $this->arrive($url)->filter('tbody tr')->each(static fn (Crawler $row): array => [
            trim($row->filter('td')->eq(4)->text()),
            trim($row->filter('td')->eq(5)->text()),
            trim($row->filter('td')->eq(6)->text()),
        ]);
    }
}
