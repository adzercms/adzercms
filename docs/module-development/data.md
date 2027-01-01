# Settings, tables and scheduled tasks

English | [Русский](data.ru.md)

Instructions for the data of a module: settings of different types, a table in the database with a list in the admin panel, a scheduled task, values of the module in texts of the site owner. You need to know PHP and Symfony and have the `Hours` module from [Pages in the admin panel and the customer account area](admin-and-account.md).

Add the texts for the new keys to both translation files, as in [the first module](../module-development.md#write-the-texts).

## Choose where to keep the data

- A setting suits a value the administrator fills in by hand: opening hours, a price, a switch. You name the field, and the site draws the form, checks the value and saves it
- A table suits records whose number grows: requests, reviews, special days. You write the entity, the migration and the pages yourself
- A file goes to [the directory for files](page-elements.md#files)
- An answer of an outside service that you can always ask for again goes to [a snapshot](page-elements.md#data-from-an-outside-service)

## Add settings of other types

The example is a mark that tells whether the company is open right now. The administrator will fill in the opening and the closing time, and the site will compare them with the clock.

Add two constants, two fields and a method to `modules/hours/src/HoursSettings.php`:

```php
private const OPEN_FROM = 'hours.open_from';
private const OPEN_TO = 'hours.open_to';

public function settingFields(): array
{
    return [
        new Field(self::LINES, t('hours.setting.lines'), Type::Lines),
        $this->dayOffField(),
        new Field(self::OPEN_FROM, t('hours.setting.open_from'), Type::Time),
        new Field(self::OPEN_TO, t('hours.setting.open_to'), Type::Time),
    ];
}

public function openNow(): bool
{
    return $this->settings->within(self::OPEN_FROM, self::OPEN_TO, now());
}
```

Show the answer in `modules/hours/templates/page.html.twig`, above the opening hours:

```twig
{% if hours.openNow %}<p>{{ 'hours.open_now'|trans }}</p>{% endif %}
```

The texts are "Opening time", "Closing time" and "We are open now".

`within()` understands a night shift too: with 20:00 and 06:00 the company is open at 23:00 and at 5:00. If one of the times is empty or both are the same, the method returns `false`. The clock runs in the time zone of PHP.

If the administrator types `25:00`, the page of settings answers "Opening time: enter a time as HH:MM" and doesn't save the value. Every type has a check like this, you don't write it yourself.

| Type | What the administrator fills in | How to read the value |
|---|---|---|
| `Type::Text` | one line | `get()` |
| `Type::Lines` | several lines | `lines()` returns a list without empty lines |
| `Type::Markup` | a long text with headings, lists and links in Markdown | `get()`, and in the template the `markup` filter: `{{ text\|markup }}` |
| `Type::Url`, `Type::Email` | an address of a page or of a mailbox | `get()` |
| `Type::Decimal` | a number, with a point or a comma | `get()` returns a string such as `1.5`, `int()` returns a whole number |
| `Type::Date` | a day in a calendar | `get()` returns `2026-12-31` |
| `Type::Time` | a time of day | `get()` returns `09:30` |
| `Type::Toggle` | on or off | `on()` returns `true` or `false` |
| `Type::Choice` | one of the options you list in `choices:` | `get()` returns the key of the option |
| `Type::Color` | a color | `get()` returns `#1a73e8` |
| `Type::Secret` | a password or a key. The site keeps it encrypted and doesn't show it again | `get()` |
| `Type::Image` | a logo or an icon up to 500 KB, SVG too | `AdzerCMS\Core\Setting\Images::url()` returns the address |
| `Type::Photo` | a photo. The site makes it smaller and converts it to WebP | `Images::url()` |
| `Type::Rows` | a small table | `entries()` returns a list of rows |
| `Type::Container` | a certificate in a `.p12` file and its password | `AdzerCMS\Core\Setting\Keychain::client()` returns the paths of the certificate and the key |

Most of the methods belong to `AdzerCMS\Core\Setting\Settings` and take the name of the setting. `entries()`, `Images::url()` and `Keychain::client()` take the `Field` itself.

- An empty setting is an empty string. If you need another value by default, set it where you read the setting: `$this->settings->int('hours.limit', 10)` returns 10 until the administrator fills in the field
- `choices:` takes the options by their keys: `choices: ['list' => t('hours.view.list'), 'table' => t('hours.view.table')]`. If the options come from the database, pass a function that returns them. Don't ask the database in `settingFields()` itself: `vendor/bin/adzercms-check` calls this method without a database
- `section: t('hours.section.schedule')` puts a heading above the field. Fields with the same heading stand together
- `page: Page::Brand` moves the field from the page of your module to a common page of settings, in this case to Branding. The other pages are `General`, `Menu`, `Mail` and `Extensions` of [`AdzerCMS\Contracts\Setting\Page`](../../packages/contracts/src/Setting/Page.php)
- `zoned: true` gives the field a value of its own on every address from [`SITE_ZONES`](../installation.md#extra-settings). `get()` returns the value of the address the visitor is on, and the value of the main site while that one is empty. Passwords and keys are the same for all the addresses, so `Type::Secret` doesn't take this mark
- `zoneOnly: true` is for a setting that makes sense only on these additional addresses, such as the currency of their prices. The main site doesn't show the field, and `get()` returns an empty string until the administrator fills it in for the address
- `inherited: fn (string $value): string => …` with `zoned: true` is for a value that an additional address takes from the main site in another form. For example, delivery costs ₽500 on the main site, and on the address with dollars it is $6. The administrator sees 6 in the empty field of this address. `get()` still returns 500: when `Settings::inherited('hours.delivery')` returns `true`, convert the value yourself
- Keep the label short, so that it fits one line of a column: the name of the setting, then the unit after a comma, such as "Price of a visit, ₽"
- If the administrator has to get a key on another site, implement `AdzerCMS\Contracts\Setting\Guided`. Its `guide()` method returns the steps, and the site shows them above the fields
- Anyone can open a picture of a setting by its address, so don't accept scans of documents this way

You can also change a setting from the console, for example in a script that prepares a new site. Without arguments the command lists all the settings, and a password is read only from the input with `--stdin`:

```sh
bin/console adzercms:setting hours.open_from 10:00
```

### Several columns in one setting

One field of the `Type::Rows` type holds the addresses and the phones of several offices. Add the field to `settingFields()` as `$this->officesField()` and write two methods in the same class:

```php
/** @return list<array<string, string>> */
public function offices(): array
{
    return $this->settings->entries($this->officesField());
}

private function officesField(): Field
{
    return new Field('hours.offices', t('hours.setting.offices'), Type::Rows, fields: [
        new Field('address', t('hours.setting.address')),
        new Field('phone', t('hours.setting.phone')),
    ]);
}
```

The template gets a row as an array with the names of the columns:

```twig
{% for office in hours.offices %}<p>{{ office.address }}, {{ office.phone }}</p>{% endfor %}
```

There are always two empty rows at the end of the form. When the administrator starts filling in the last one, another appears below it. To remove a row, the administrator clears its cells. If there are dozens of rows, or you need search and links to a certain row, make a table in the database.

### Check a value yourself

The type checks only the form of a value. Write other rules in a class with the `Rule` interface. For example, more than seven lines of opening hours don't fit on the page, `modules/hours/src/LinesRule.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Rule;

use function Symfony\Component\Translation\t;

final readonly class LinesRule implements Rule
{
    private const LINES = 7;

    public function check(Field $field, string $value): ?Refusal
    {
        return 'hours.lines' === $field->name && \count(explode("\n", $value)) > self::LINES ? new Refusal(t('hours.setting.lines_limit', ['count' => self::LINES])) : null;
    }
}
```

The text of the key is "Opening hours take up to {count} lines". The site calls `check()` before it saves any setting of any module, that's why the method compares the name first. An empty value isn't checked: with it the administrator removes the setting.

## Keep records in your own table

Before holidays the company closes earlier, and there are several such days in a year. The administrator will keep a list of short days, and visitors will see the coming ones on the site.

### 1. Describe the record

Create `modules/hours/src/Entity/ShortDay.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Entity;

use Acme\Hours\Repository\ShortDayRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ShortDayRepository::class)]
#[ORM\Table(name: 'hours_short_day')]
#[ORM\UniqueConstraint(name: 'uniq_hours_short_day', columns: ['day'])]
class ShortDay
{
    public const HOURS = 64;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $day,
        #[ORM\Column(length: self::HOURS)]
        private string $hours,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getHours(): string
    {
        return $this->hours;
    }

    public function change(\DateTimeImmutable $day, string $hours): void
    {
        $this->day = $day;
        $this->hours = $hours;
    }
}
```

- Start the name of the table with the name of your module
- The unique constraint keeps the same day from getting into the table twice, even if two administrators add it at the same moment
- Don't give columns names that mean something in SQL, such as `order` or `key`: the database will refuse to save the record
- Keep a price in a string with `#[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]`: a `float` loses kopecks

If a record belongs to a customer, say what happens to it when the administrator deletes the customer:

```php
#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
private User $user;
```

With `CASCADE` the record is deleted together with the customer. With `SET NULL` and a `?User` property it stays without an owner. If you specify neither, the database doesn't let the administrator delete a customer who has records.

### 2. Create the table

A migration creates the table. Make a directory for migrations and generate an empty class in it:

```sh
mkdir modules/hours/migrations
APP_ENV=dev bin/console doctrine:migrations:generate --namespace='Acme\Hours\Migrations'
```

The command names the created file. Until you describe the table in it, the migration stops with an error. Describe the same columns as in the entity:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224105113 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $days = Table::editor()
            ->setUnquotedName('hours_short_day')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('day')->setTypeName(Types::DATE_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('hours')->setTypeName(Types::STRING)->setLength(64)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('uniq_hours_short_day')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('day')->create())
            ->create();

        foreach ($this->platform->getCreateTableSQL($days) as $sql) {
            $this->addSql($sql);
        }
    }
}
```

- The database makes the SQL out of this description itself, so one migration works on MySQL, MariaDB and PostgreSQL. SQL typed by hand often works on one of them only
- Write the length as a number and not as `ShortDay::HOURS`. You may change the class in a year, and this migration has to create the first version of the table on every new site
- Leave `isTransactional()` as it is: MySQL can't undo a change of a table

Apply the migration and compare the database with the entities:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
APP_ENV=dev bin/console doctrine:schema:update --dump-sql
```

If the second command answers "Nothing to update", the table matches the entity. Otherwise it prints the SQL your migration lacks. On a server you don't need these commands: the table is created when [the site is updated](../maintenance.md#change-the-site).

### 3. Read the records

Create `modules/hours/src/Repository/ShortDayRepository.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Repository;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Ui\Table;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

use function Symfony\Component\Clock\now;

/** @extends ServiceEntityRepository<ShortDay> */
class ShortDayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShortDay::class);
    }

    /** @return list<ShortDay> */
    public function listing(Table $table): array
    {
        $builder = $this->createQueryBuilder('d');
        $table->search($builder, 'd.hours')->apply($builder);

        return $table->paginate($builder->addOrderBy('d.id')->getQuery());
    }

    /** @return list<ShortDay> */
    public function upcoming(): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.day >= :today')
            ->setParameter('today', now(), Types::DATE_IMMUTABLE)
            ->orderBy('d.day')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();
    }

    public function dropPast(): int
    {
        return (int) $this->createQueryBuilder('d')
            ->delete()
            ->where('d.day < :today')
            ->setParameter('today', now(), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
```

- `listing()` returns one page of the list for the admin panel. `Table` knows what the administrator has picked: `search()` looks for the text of the search in the fields you list and ignores the case of the letters, `apply()` adds the order and the filters to the query, `paginate()` loads the records of the open page
- Every list has a search. If the query leaves out the text, `paginate()` throws an exception. For a condition of your own, such as a number of a record, take the text from `$table->term()`
- The order by `d.id` comes last. Without it, records with the same value could get on two pages at once
- `upcoming()` returns the days for the page of the site, `dropPast()` deletes the days that have passed. You will need it for [the nightly command](#run-code-on-a-schedule)

### 4. Save the records

Create `modules/hours/src/ShortDays.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\ShortDay;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Refusal;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class ShortDays
{
    public function __construct(private ShortDayRepository $days, private EntityManagerInterface $em)
    {
    }

    public function save(?ShortDay $record, string $day, string $hours): ?Refusal
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        $hours = trim($hours);
        if (false === $date || '' === $hours || mb_strlen($hours) > ShortDay::HOURS) {
            return new Refusal(t('hours.short_day.unfilled', ['length' => ShortDay::HOURS]));
        }

        $same = $this->days->findOneBy(['day' => $date]);
        if (null !== $same && $same !== $record) {
            return new Refusal(t('hours.short_day.taken'));
        }

        if (null === $record) {
            $this->em->persist(new ShortDay($date, $hours));
        } else {
            $record->change($date, $hours);
        }
        $this->em->flush();

        return null;
    }

    public function drop(ShortDay $record): void
    {
        $this->em->remove($record);
        $this->em->flush();
    }
}
```

`save()` adds a day when `$record` is `null` and changes the given day otherwise. If the day can't be saved, the method returns the reason, and the administrator sees it in the form.

### 5. Make the page with the list

Create the controller `modules/hours/src/Controller/Admin/ShortDayController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller\Admin;

use Acme\Hours\Entity\ShortDay;
use Acme\Hours\Repository\ShortDayRepository;
use Acme\Hours\ShortDays;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Core\Ui\Table;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/hours/short-days')]
#[IsGranted(Role::ADMIN)]
final class ShortDayController extends AbstractController
{
    public const LIST = 'hours_admin_short_days';

    public function __construct(private readonly ShortDays $days, private readonly GuardedSave $saves)
    {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function list(Request $request, ShortDayRepository $repository): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::of('day', t('hours.short_day.day'), 'd.day'),
            Column::of('hours', t('hours.short_day.hours'), 'd.hours'),
            Column::plain('actions'),
        ], 'day', creation: [['route' => 'hours_admin_short_day_new', 'params' => [], 'label' => t('hours.short_day.add')]]);

        return $this->render('@Hours/admin/short_days.html.twig', ['table' => $table, 'rows' => $repository->listing($table)]);
    }

    #[Route('/new', name: 'hours_admin_short_day_new', methods: ['GET', 'POST'])]
    public function add(Request $request): Response
    {
        return $this->form($request, null);
    }

    #[Route('/{id}', name: 'hours_admin_short_day', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(ShortDay $record, Request $request): Response
    {
        return $this->form($request, $record);
    }

    #[Route('/{id}/drop', name: 'hours_admin_short_day_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(ShortDay $record, Request $request): Response
    {
        $this->days->drop($record);
        $this->addFlash('success', t('hours.short_day.dropped'));

        return $this->redirect(Back::of($request, $this->generateUrl(self::LIST)));
    }

    private function form(Request $request, ?ShortDay $record): Response
    {
        $stored = null === $record ? null : self::stored($record);
        $refusal = null;
        if ($request->isMethod('POST')) {
            $refusal = $this->save($record, $request->request->getString('day'), $request->request->getString('hours'));
            if (null === $refusal) {
                $this->addFlash('success', t('hours.short_day.saved'));

                return Fragment::go($this->generateUrl(self::LIST));
            }
        }

        return $this->render('@Hours/admin/_short_day.html.twig', [
            'record' => $record,
            'stored' => $stored,
            'input' => $request->isMethod('POST') ? $request->request->all() : $stored?->values,
            'refusal' => $refusal,
        ]);
    }

    private function save(?ShortDay $record, string $day, string $hours): ?Refusal
    {
        $save = fn (): ?Refusal => $this->days->save($record, $day, $hours);

        return null === $record ? $save() : $this->saves->record($record, static fn (): Stored => self::stored($record), $save);
    }

    private static function stored(ShortDay $record): Stored
    {
        return new Stored('short_day', ['id' => $record->getId(), 'day' => $record->getDay()->format('Y-m-d'), 'hours' => $record->getHours()]);
    }
}
```

- `Table::of()` describes the list: the route of the page, the columns, the column the list is sorted by at first, and in `creation` the buttons that add a record. The site puts them next to the heading of the page, and an empty list shows them once more under the line "No records". The administrator sorts the list by a click on a heading, and the site splits it into pages of 50 rows
- `Column::of()` takes the key of the column, its heading and the field of the entity to sort by. `Column::plain()` is a column without a heading, here it holds the buttons
- `Back::of()` returns the administrator to the same page of the list with the same order. It works together with the button from the template below
- `GuardedSave` protects from this case: two administrators have opened the same day, one has changed the hours, and the other one presses "Save" in the old window. Without the protection the second form would erase the change. With it, the site doesn't save the form and asks to open it again. `Stored` names the values to compare, `opened_field()` in the template remembers them

The page is `modules/hours/templates/admin/short_days.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.short_day.title'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_table.html.twig' %}
    {% block row %}
        <tr>
            <td>{{ 'core.moment.day'|trans({at: row.day}) }}</td>
            <td>{{ row.hours }}</td>
            {% include '@Theme/_row_actions.html.twig' with {
                edit: path('hours_admin_short_day', {id: row.id}),
                drop: path('hours_admin_short_day_drop', {id: row.id}),
                confirm: 'hours.short_day.confirm'|trans({day: row.day}),
            } %}
        </tr>
    {% endblock %}
{% endembed %}
{% endblock %}
```

`@Theme/_table.html.twig` draws the search, the headings and the page numbers, and you draw one row. The cells go in the same order as the columns in the controller. `@Theme/_row_actions.html.twig` adds the buttons with a pencil and a trash can, and the second one asks the question from `confirm` first.

The window with the form is `modules/hours/templates/admin/_short_day.html.twig`:

```twig
{% import '@Theme/_refusal.html.twig' as refusals %}

{% include '@Theme/_modal_header.html.twig' with {title: 'hours.short_day.title'|trans} only %}

<div class="modal-body">
    {% if refusal %}{{ refusals.reason(refusal) }}{% endif %}
    <form hx-post="{{ record ? path('hours_admin_short_day', {id: record.id}) : path('hours_admin_short_day_new') }}" hx-target="#record">
        {{ csrf_field() }}{% if stored %}{{ opened_field(stored) }}{% endif %}
        <div class="fields">
            <label>{{ 'hours.short_day.day'|trans }}
                <input type="date" name="day" value="{{ input.day ?? '' }}" required>
            </label>
            <label>{{ 'hours.short_day.hours'|trans }}
                <input type="text" name="hours" value="{{ input.hours ?? '' }}" maxlength="{{ constant('Acme\\Hours\\Entity\\ShortDay::HOURS') }}" required>
            </label>
        </div>
        <button type="submit">{{ 'core.action.save'|trans }}</button>
    </form>
</div>
```

### 6. Show the days to visitors

In `modules/hours/src/HoursItems.php`, add the page to the menu of the admin panel:

```php
Area::Admin => [
    new MenuItem(DayOffController::PAGE, t('hours.title'), 350, icon: 'calendar'),
    new MenuItem(ShortDayController::LIST, t('hours.short_day.title'), 351, icon: 'clock'),
],
```

In `modules/hours/src/Controller/HoursController.php`, pass the coming days to the page of the site:

```php
public function page(HoursSettings $settings, ShortDayRepository $days): Response
{
    return $this->render('@Hours/page.html.twig', ['hours' => $settings, 'short_days' => $days->upcoming()]);
}
```

And show them in `modules/hours/templates/page.html.twig`, below the opening hours:

```twig
{% for day in short_days %}<p class="short-day">{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}</p>{% endfor %}
```

The texts:

| Key | Text |
|---|---|
| `hours.short_day.title` | Short days |
| `hours.short_day.add` | Add a day |
| `hours.short_day.day` | Day |
| `hours.short_day.hours` | Opening hours |
| `hours.short_day.notice` | {day, date, ::MMMMd}: {hours} |
| `hours.short_day.confirm` | Delete {day, date, ::MMMMd}? |
| `hours.short_day.saved` | The day is saved |
| `hours.short_day.dropped` | The day is deleted |
| `hours.short_day.taken` | This day is already in the list |
| `hours.short_day.unfilled` | Enter the day and the hours, up to {length} characters |

Now open "Short days" in the menu of the admin panel and add December 31 with the hours `10:00–15:00`. The day appears in the list and on `http://127.0.0.1:8080/hours`. Add the same day once more, and the window answers "This day is already in the list".

### 7. Name the packages and write a test

Add the new packages to `require` in `modules/hours/composer.json` and run `composer update acme/hours`:

```json
"ext-mbstring": "*",
"doctrine/dbal": "^4.5",
"doctrine/doctrine-bundle": "^3.3",
"doctrine/migrations": "^3.9",
"doctrine/persistence": "^4.2",
```

Create `modules/hours/tests/ShortDaysTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class ShortDaysTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const LIST = '/admin/hours/short-days';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-24');
        $this->admin();
    }

    public function testVisitorSeesShortDayAddedByAdministrator(): void
    {
        $this->post(self::LIST.'/new', ['day' => '2026-12-31', 'hours' => '10:00–15:00']);

        $page = $this->client->request('GET', '/hours');

        self::assertSame('December 31: 10:00–15:00', $page->filter('.short-day')->text());
    }

    public function testFormOpenedBeforeAnotherChangeIsNotSaved(): void
    {
        $day = new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00');
        $this->em->persist($day);
        $this->em->flush();

        $this->assertStaleFormRefused(
            self::LIST.'/'.$day->getId(),
            static fn (string $hours): array => ['day' => '2026-12-31', 'hours' => $hours],
            'hours',
        );
    }
}
```

`assertStaleFormRefused()` opens the form, changes the record in another window and checks that the first form isn't saved. It takes the address of the form, a function that returns the fields of the form, and the name of a text field.

Add [the test of migrations](../module-development.md#tests) to the test suite too: it fails if you change the entity and forget the migration.

### What else a list can do

- Filters. `Filter::select('status', t('hours.status.any'), ['new' => t('hours.status.new')])->on('d.status')` adds a list of options and narrows the query by the `d.status` field. `Filter::cases()` takes the options from an enum with the `AdzerCMS\Contracts\Ui\Titled` interface, `Filter::tabs()` shows them as tabs above the list
- Numbers on the tabs. `Filter::tabs('status', t('hours.status.new'), ['closed' => t('hours.status.closed')], ['' => 3, 'closed' => 12], alert: '')` puts the number of records in a circle after the label of a tab. The numbers go by the value of the option, the first tab has an empty key. `alert` names the tab whose number above zero is red, such as the records the menu counts
- Filters of an empty list. A list without records hides the search and the filters with `on()`. If an option of a filter shows records the list leaves out by default, such as closed ones, don't call `on()`: read the option with `$table->value('status')` and narrow the query yourself, and the filter stays in place
- Narrow screens. `Column::of(…)->aside()` hides a column on a phone. Give the class to its cell too: `<td class="{{ table.aside('hours') }}">`. If a row can't be chosen without the hidden value, repeat it under the name of the record: `<span class="show-sm">{{ badge(row.status) }}</span>` shows only while the column is hidden
- Two lists on one page. Give the second one a name, `id: 'archive'`, and the order and the page of each list change separately. A heading above a list is `{% embed '@Theme/_table.html.twig' with {heading: 'hours.archive'} %}`
- A list on a tab. Pass the parameters of the tab in `sticky:`, such as `sticky: ['tab' => 'days']`, otherwise a click on a heading opens the first tab
- Parts of a list on a page that has tabs already. Take `Filter::choice('status', ['new' => t('hours.status.new'), 'closed' => t('hours.status.closed')], 'new', counts: ['new' => 3, 'closed' => 12])` in place of `Filter::tabs()`, so the page keeps one row of tabs. The third argument is the option chosen at first, the numbers stand in brackets after the options. Read the option with `$filter->pick($table->value('status'))`
- Another number of rows on a page: `size: 20`
- Data that isn't in your database, such as an answer of another service. Describe the columns with `Column::live('name', t('hours.name'), static fn (array $row): string => $row['name'])`, add `live: true` to `Table::of()` and get the rows with `$table->rows($rows)`. The site searches, sorts and splits the array into pages itself
- An order the administrator sets by dragging the rows. The entity implements `AdzerCMS\Core\Ui\Placed`, the list gets `order: Order::of(…)`, and the controller saves the new order with `Order::place()`. A working example is the stages of requests: [the list](../../packages/leads/src/StageTab.php), [the controller](../../packages/leads/src/Controller/Admin/StageController.php), [the template](../../packages/leads/templates/admin/_stages.html.twig)

## Show who changed a record

The "Journal" section of the admin panel shows which administrator has shortened a day: every row tells the date, the administrator, the record, the field and its value before and after the edit. Your records get there when you mark their entity:

```php
use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Recorded;

#[Journaled('hours.journal.day')]
class ShortDay implements Recorded
{
    public function journalName(): string
    {
        return $this->day->format('Y-m-d');
    }
}
```

- `hours.journal.day` is the key of a translation, the administrator sees the text of it in the Section column. Add a text for each property too, such as `hours.journal.day.hours`. Without it the journal shows the name of the property. If the form has a text for the field already, name its key: `#[Journaled('hours.journal.day', labels: ['hours' => 'hours.short_day.hours'])]`
- `journalName()` returns the name of the record in the journal. The name stays there after the record is deleted
- The journal keeps the edits of administrators. With `#[Journaled('hours.journal.day', everyone: true)]` it keeps the edits of customers and of scheduled tasks as well
- Put `#[Observed]` from the same namespace on a property the site changes itself, such as a counter or the time of the last check: its changes don't get to the journal
- Put `#[Concealed]` on a property with a password or a key: the journal shows that the value has changed, but not the value
- An action that changes no property, such as a restart of a server, gets to the journal by a property of its own: `#[ORM\Column(type: ActType::NAME, nullable: true)] private ?Act $lastAct = null`, both classes are in `AdzerCMS\Core\Journal`. Set it on every action: `$this->lastAct = new Act('hours.act.restart', 'nginx')`. The first argument is the key of a translation that takes `{subject}`, the second one is a name or a key too. The same action done twice makes two rows of the journal
- To show the edits of one record on its page, call `history()` of `AdzerCMS\Core\Journal\JournalRows` with the class and the ID of the record. It finds the edits made before the record was renamed too. A working example is the [History tab](../../packages/admin/src/UserHistory.php) of a user

The site writes to the journal when Doctrine saves the entity. A query such as `UPDATE` in DQL or SQL goes past the journal.

## Change a table later

To let the administrator write down why the day is short, add a property to the entity:

```php
#[ORM\Column(length: 255, nullable: true)]
private ?string $note = null;
```

Then generate a new migration, as in [Create the table](#2-create-the-table), and add the column in its `up()` method:

```php
$days = $this->sm->introspectTableByUnquotedName('hours_short_day');
$noted = $days->edit()
    ->addColumn(Column::editor()->setUnquotedName('note')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create())
    ->create();

foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($days, $noted)) as $sql) {
    $this->addSql($sql);
}
```

- Don't edit a migration after the commit. A site that has already applied it won't run it again, and its table will differ from the entity. The `pre-commit` hook rejects such an edit
- If only the code of the migration changes and its SQL stays the same, for example after an update of a library, name the file in the commit: `ADZERCMS_MIGRATION_EDIT='modules/hours/migrations/Version20261224105113.php' git commit`. Separate several files with spaces
- Change only the tables of your own module, the hook checks this too. If you move a table to another module that yours requires, write the migration in your module and name the file in `ADZERCMS_MIGRATION_HANDOVER`
- You may rename the namespace of a module or move a migration to another module. Keep the number of the migration and name the former namespace in the bundle of the module that has it now, otherwise the site runs the migration again. The hook checks this too

  ```php
  public static function formerMigrations(): array
  {
      return ['Acme\Timetable\Migrations'];
  }
  ```

## Translate the texts of a record

If the site also opens in English at an address of its own from [`SITE_ZONES`](../installation.md#extra-settings), the administrator types the note of a short day in English too.

Name the texts to translate in the entity. `TranslatedRecord` and `TranslatedTexts` are in `AdzerCMS\Core\Site`:

```php
class ShortDay implements TranslatedRecord
{
    use TranslatedTexts;

    public const NOTE = 255;

    public static function translated(): array
    {
        return ['note' => self::NOTE];
    }

    public function getNote(): ?string
    {
        return $this->translation('note') ?? $this->note;
    }
```

`translated()` returns the names of the texts and the longest length of each, `null` if a text may be of any length. `translation()` returns the text in the language of the address the visitor is on, or `null` if nobody has translated it yet.

The translations are kept in the `translations` column of the same table. Add it with a migration:

```php
->addColumn(Column::editor()->setUnquotedName('translations')->setTypeName(Types::JSON)->setNotNull(false)->create())
```

In the form, put the fields for the translations right after the note:

```twig
{% include '@Theme/_translations.html.twig' with {
    field: 'note',
    label: 'hours.short_day.note',
    limit: constant('Acme\\Hours\\Entity\\ShortDay::NOTE'),
    translations: record ? record.translations : {},
} only %}
```

And save what the administrator has typed. `$languages` is the `AdzerCMS\Core\Site\RecordLanguages` service:

```php
$translations = $languages->sent(ShortDay::class, $request->request->all()['translations'] ?? null);
$refusals = $languages->refusals(ShortDay::class, $translations);
if ([] === $refusals) {
    $record->translate($translations);
}
```

Now the form asks for the note twice, in the language of the site and in English. The admin panel always shows the note itself, only the visitors of the English address see the translation.

- The fields appear only if one of the addresses in `SITE_ZONES` has a language other than the site
- `rows: 6` instead of `limit` draws a large field, for a long text
- `refusals()` finds translations that are too long. Pass its answer to the template as `refusals`, and the administrator sees the reason under the field
- Add `$record->getTranslations()` to the values of `Stored`. Otherwise two administrators who edit the same day can erase each other's translation
- Read the texts with the methods of the entity. A query that selects the column itself, such as `SELECT d.note`, returns the note without a translation

## Run code on a schedule

Days that have passed are of no use in the table. Delete them every night with a console command, `modules/hours/src/Command/ShortDaysCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Schedule\Scheduled;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'hours:short-days', description: 'Removes the short days that have passed')]
#[Scheduled('20 3 * * *')]
final class ShortDaysCommand
{
    public function __construct(private readonly ShortDayRepository $days)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('short days removed: %d', $this->days->dropPast()));

        return Command::SUCCESS;
    }
}
```

Add `"symfony/console": "7.4.*"` to `require` of the module and run the command by hand: `APP_ENV=dev bin/console hours:short-days`. It answers `short days removed: 0`.

`Scheduled` takes the time in the format of cron, here it's 3:20 every night in the time zone of PHP. The owner of the site doesn't have to change anything: [the scheduler](../maintenance.md#scheduler) of the site finds the command itself.

- The scheduler runs the command without arguments, so don't make any of them required
- If the command is still working when its time comes again, the scheduler skips that run. You don't need a lock of your own
- A command that hands long work to several processes would hold up the next runs until the longest of them ends. Declare it as `#[Scheduled('*/2 * * * *', concurrent: true)]`: the scheduler starts it at every due time, and the number of processes at once is up to a lock of your own
- If the server was off at that minute, the run isn't repeated later. Write the command so that the next run finishes the work, as this one does: it deletes all the days that have passed, not only yesterday
- Return `Command::FAILURE` only when the work has failed: the scheduler saves the exit code for the [monitoring](../maintenance.md#scheduler) of the site. If there is nothing to do, or the administrator hasn't filled in the settings of the module yet, return `Command::SUCCESS`

## Let the owner insert values into texts

The owner writes the opening hours in the footer, on the "Contacts" page and in an answer of the help center. When the hours change, all these texts have to be edited. Give the owner a value, and the site will put the current hours in each place, `modules/hours/src/HoursValues.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use AdzerCMS\Contracts\Text\ValueSection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class HoursValues implements ValueSection
{
    public function __construct(private HoursSettings $settings, private UrlGeneratorInterface $urls)
    {
    }

    public function values(): array
    {
        return [
            'schedule' => $this->settings->lines(),
            'page' => $this->urls->generate(HoursController::PAGE, [], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }
}
```

Open "Settings", "Branding", and write in the "Site footer" field:

```text
We are open: {{hours.schedule}}. [More]({{hours.page}})
```

The footer of the site shows the hours from the settings. All the values are listed under the field, in "Values to insert into the text". If the owner makes a mistake in a name, the site doesn't save the text and names the unknown value.

- The name consists of the name of the module in lowercase and the key from `values()`
- A value is a string, a number or a list. The site joins a list with commas
- Return only what any visitor may see: the text is open to everyone
- Make addresses absolute: the customer account area may be on another domain, and a short address wouldn't work there. If the page can be closed in the settings, return its address only while the page is open

The values work in every field of the `Type::Markup` type, in your module too, if the template prints it with the `markup` filter.

## Choose the texts the owner may edit

In "References", "Translations", the administrator can edit any text of the site, down to the buttons of the admin panel. If you make a site for a customer, leave them only the texts of the public pages, `modules/hours/src/OwnerTexts.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use AdzerCMS\Admin\TranslationScope;

use function Symfony\Component\Translation\t;

final readonly class OwnerTexts implements TranslationScope
{
    public function place(string $domain, string $message): ?array
    {
        return \in_array($message, ['hours.title', 'hours.open_now'], true) ? ['label' => t('hours.title'), 'route' => HoursController::PAGE] : null;
    }
}
```

The interface belongs to the admin panel, so add `"adzercms/admin": "^1.0"` to `require` of the module.

- The site calls `place()` for every text and gets the file of the text, such as `messages`, and its key. Return `null`, and the text disappears from the list and can't be edited by a direct address either
- `label` is shown in the "Shown on" column. With `route` it becomes a link to the page, the parameters of the address go to `parameters`
- Texts with braces, such as `Delete {day}?`, never get into the list: a mistake in the braces would break the page
- Texts of settings stay in the list whatever you return

One class like this works on a site. Put it into the module you make for this site, and not into a module you publish: it hides the texts of all the other modules.
