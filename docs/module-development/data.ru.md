# Настройки, таблицы и задания по расписанию

[English](data.md) | Русский

Инструкция по данным модуля: настройки разных типов, таблица в базе данных и список записей в админке, задание по расписанию, значения модуля в текстах владельца сайта. Нужны знание PHP и Symfony и модуль `Hours` из инструкции [«Страницы в админке и личном кабинете»](admin-and-account.ru.md).

Тексты для новых ключей добавляйте в оба файла перевода, как [в первом модуле](../module-development.ru.md#написать-тексты).

## Выберите, где хранить данные

- Настройка подходит для значения, которое администратор вписывает сам: часы работы, цена, переключатель. Вы называете поле, а сайт рисует форму, проверяет значение и сохраняет его
- Таблица подходит для записей, которых становится всё больше: заявок, отзывов, особых дней. Сущность, миграцию и страницы вы пишете сами
- Файл сохраняйте [в каталог для файлов](page-elements.ru.md#файлы)
- Ответ внешнего сервиса, который всегда можно запросить снова, сохраняйте [в снимок](page-elements.ru.md#данные-внешнего-сервиса)

## Добавьте настройки других типов

Пример — отметка, открыта ли компания прямо сейчас. Администратор впишет время открытия и закрытия, а сайт сравнит их с часами.

Добавьте в `modules/hours/src/HoursSettings.php` две константы, два поля и метод:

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

Покажите ответ в `modules/hours/templates/page.html.twig`, над часами работы:

```twig
{% if hours.openNow %}<p>{{ 'hours.open_now'|trans }}</p>{% endif %}
```

Тексты — «Время открытия», «Время закрытия» и «Сейчас открыто».

`within()` понимает и ночную смену: если указать 20:00 и 06:00, компания открыта и в 23:00, и в 5:00. Когда одно из полей пустое или время в них одинаковое, метод возвращает `false`. Время считается по часовому поясу PHP.

Если администратор впишет `25:00`, страница настроек ответит «Время открытия: введите время в виде ЧЧ:ММ» и не сохранит значение. Такая проверка есть у каждого типа, писать её не нужно.

| Тип | Что заполняет администратор | Как прочитать значение |
|---|---|---|
| `Type::Text` | одна строка | `get()` |
| `Type::Lines` | несколько строк | `lines()` возвращает список без пустых строк |
| `Type::Markup` | длинный текст с заголовками, списками и ссылками в Markdown | `get()`, а в шаблоне — фильтр `markup`: `{{ text\|markup }}` |
| `Type::Url`, `Type::Email` | адрес страницы или почты | `get()` |
| `Type::Decimal` | число с точкой или запятой | `get()` возвращает строку, например `1.5`, `int()` — целое число |
| `Type::Date` | день в календаре | `get()` возвращает `2026-12-31` |
| `Type::Time` | время суток | `get()` возвращает `09:30` |
| `Type::Toggle` | включено или выключено | `on()` возвращает `true` или `false` |
| `Type::Choice` | один из вариантов, которые вы перечислите в `choices:` | `get()` возвращает ключ варианта |
| `Type::Color` | цвет | `get()` возвращает `#1a73e8` |
| `Type::Secret` | пароль или ключ. Сайт хранит его зашифрованным и больше не показывает | `get()` |
| `Type::Image` | логотип или значок до 500 КБ, можно SVG | `AdzerCMS\Core\Setting\Images::url()` возвращает адрес |
| `Type::Photo` | фотография. Сайт уменьшает её и переводит в WebP | `Images::url()` |
| `Type::Rows` | небольшая таблица | `entries()` возвращает список строк |
| `Type::Container` | сертификат в файле `.p12` и пароль к нему | `AdzerCMS\Core\Setting\Keychain::client()` возвращает пути к сертификату и ключу |

Почти все эти методы есть у класса `AdzerCMS\Core\Setting\Settings`, им нужно имя настройки. В `entries()`, `Images::url()` и `Keychain::client()` передавайте само поле `Field`.

- Незаполненная настройка — это пустая строка. Если по умолчанию нужно другое значение, задайте его там, где читаете настройку: `$this->settings->int('hours.limit', 10)` возвращает 10, пока администратор не заполнит поле
- В `choices:` перечислите варианты по ключам: `choices: ['list' => t('hours.view.list'), 'table' => t('hours.view.table')]`. Если варианты лежат в базе данных, передайте функцию, которая их вернёт. В самом `settingFields()` к базе не обращайтесь: `vendor/bin/adzercms-check` вызывает этот метод без базы данных
- `section: t('hours.section.schedule')` ставит над полем заголовок. Поля с одинаковым заголовком стоят вместе
- `page: Page::Brand` переносит поле со страницы вашего модуля на общую страницу настроек, в этом случае — в «Фирменный стиль». Другие страницы — `General`, `Menu`, `Mail` и `Extensions` из [`AdzerCMS\Contracts\Setting\Page`](../../packages/contracts/src/Setting/Page.php)
- `zoned: true` даёт полю своё значение на каждом адресе из [`SITE_ZONES`](../installation.ru.md#дополнительные-настройки). `get()` возвращает значение того адреса, на котором находится посетитель, а пока оно пустое — значение основного сайта. Пароли и ключи у всех адресов общие, поэтому с `Type::Secret` этот признак не работает
- `zoneOnly: true` нужен настройке, которая имеет смысл только на этих дополнительных адресах, например валюте их цен. На основном сайте поля нет, а `get()` возвращает пустую строку, пока администратор не заполнит поле для адреса
- `inherited: fn (string $value): string => …` вместе с `zoned: true` нужен значению, которое дополнительный адрес берёт у основного сайта в другом виде. Например, доставка на основном сайте стоит 500 ₽, а на адресе с долларами — 6 $. В пустом поле этого адреса администратор видит 6. `get()` по-прежнему возвращает 500: если `Settings::inherited('hours.delivery')` вернул `true`, переведите значение сами
- Подпись делайте короткой, чтобы она поместилась в одну строку колонки: название настройки, а после запятой единица, например «Цена выезда, ₽»
- Если ключ доступа нужно получить на другом сайте, реализуйте интерфейс `AdzerCMS\Contracts\Setting\Guided`. Его метод `guide()` возвращает шаги, и сайт покажет их над полями
- Картинку из настройки может открыть по адресу кто угодно, поэтому не принимайте так сканы документов

Настройку можно изменить и из консоли, например в скрипте, который готовит новый сайт. Без аргументов команда показывает все настройки, а пароль принимает только из ввода, с параметром `--stdin`:

```sh
bin/console adzercms:setting hours.open_from 10:00
```

### Несколько колонок в одной настройке

Адреса и телефоны нескольких офисов поместятся в одно поле типа `Type::Rows`. Добавьте в `settingFields()` поле `$this->officesField()`, а в тот же класс — два метода:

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

В шаблоне строка таблицы — это массив, его ключи — имена колонок:

```twig
{% for office in hours.offices %}<p>{{ office.address }}, {{ office.phone }}</p>{% endfor %}
```

В конце формы всегда есть две пустые строки. Когда администратор начинает заполнять последнюю, под ней появляется ещё одна. Чтобы удалить строку, администратор очищает её ячейки. Если строк десятки, если по ним нужен поиск или на строку нужно ссылаться, создайте таблицу в базе данных.

### Проверьте значение сами

Тип проверяет только вид значения. Другие правила напишите в классе с интерфейсом `Rule`. Например, больше семи строк с часами работы не помещаются на странице, `modules/hours/src/LinesRule.php`:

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

Текст ключа — «В часах работы может быть не больше {count} строк». Сайт вызывает `check()` перед сохранением любой настройки любого модуля, поэтому метод сначала сравнивает имя. Пустое значение не проверяется: так администратор убирает настройку.

## Храните записи в своей таблице

Перед праздниками компания закрывается раньше, и таких дней в году несколько. Администратор будет вести список сокращённых дней, а посетители увидят на сайте ближайшие из них.

### 1. Опишите запись

Создайте файл `modules/hours/src/Entity/ShortDay.php`:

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

- Имя таблицы начинайте с имени модуля
- Ограничение уникальности не даст одному дню попасть в таблицу дважды, даже если два администратора добавят его одновременно
- Не называйте колонки словами, которые что-то значат в SQL, например `order` или `key`: база данных откажется сохранить запись
- Цену храните в строке с `#[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]`: `float` теряет копейки

Если запись принадлежит клиенту, укажите, что с ней станет, когда администратор удалит этого клиента:

```php
#[ORM\ManyToOne]
#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
private User $user;
```

С `CASCADE` запись удалится вместе с клиентом. С `SET NULL` и свойством типа `?User` она останется без владельца. Если не указать ничего, база данных не даст администратору удалить клиента, у которого есть записи.

### 2. Создайте таблицу

Таблицу создаёт миграция. Создайте каталог для миграций и сгенерируйте в нём пустой класс:

```sh
mkdir modules/hours/migrations
APP_ENV=dev bin/console doctrine:migrations:generate --namespace='Acme\Hours\Migrations'
```

Команда назовёт созданный файл. Пока вы не опишете в нём таблицу, миграция останавливается с ошибкой. Опишите те же колонки, что и в сущности:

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

- SQL по этому описанию составит сама библиотека базы данных, поэтому одна миграция работает на MySQL, MariaDB и PostgreSQL. SQL, написанный вручную, часто подходит только одной из них
- Длину пишите числом, а не через `ShortDay::HOURS`. Через год вы можете изменить класс, а эта миграция должна создавать на каждом новом сайте первую версию таблицы
- `isTransactional()` оставьте как есть: MySQL не умеет отменять изменения таблиц

Примените миграцию и сравните базу данных с сущностями:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
APP_ENV=dev bin/console doctrine:schema:update --dump-sql
```

Если вторая команда ответила `Nothing to update`, таблица совпадает с сущностью. Иначе команда покажет SQL, которого не хватает в вашей миграции. На сервере эти команды не нужны: таблица появится, когда [сайт обновится](../maintenance.ru.md#изменить-сайт).

### 3. Прочитайте записи

Создайте файл `modules/hours/src/Repository/ShortDayRepository.php`:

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

- `listing()` возвращает одну страницу списка для админки. `Table` знает, что выбрал администратор: `search()` ищет набранный текст в перечисленных полях и не различает большие и маленькие буквы, `apply()` добавляет к запросу порядок и отборы, `paginate()` загружает записи открытой страницы
- Поиск есть у каждого списка. Если запрос не учёл набранный текст, `paginate()` бросит исключение. Для своего условия, например поиска по номеру записи, возьмите текст из `$table->term()`
- Порядок по `d.id` стоит последним. Без него записи с одинаковым значением могли бы попасть сразу на две страницы
- `upcoming()` возвращает дни для страницы сайта, `dropPast()` удаляет прошедшие дни. Он понадобится [ночной команде](#выполняйте-код-по-расписанию)

### 4. Сохраните записи

Создайте файл `modules/hours/src/ShortDays.php`:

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

Если `$record` равен `null`, `save()` добавляет день, иначе изменяет переданный. Когда день сохранить нельзя, метод возвращает причину, и администратор увидит её в форме.

### 5. Сделайте страницу со списком

Создайте контроллер `modules/hours/src/Controller/Admin/ShortDayController.php`:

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

- `Table::of()` описывает список: маршрут страницы, колонки, колонку, по которой список отсортирован сначала, а в `creation` — кнопки, которые добавляют запись. Сайт ставит их рядом с заголовком страницы, а в пустом списке показывает ещё раз под строкой «Записей нет». Администратор сортирует список щелчком по заголовку, а сайт делит его на страницы по 50 строк
- В `Column::of()` передайте ключ колонки, заголовок и поле сущности, по которому её сортировать. `Column::plain()` — колонка без заголовка, здесь в ней стоят кнопки
- `Back::of()` возвращает администратора на ту же страницу списка с тем же порядком. Адрес этой страницы передаёт кнопка из шаблона ниже
- `GuardedSave` защищает от такого случая: два администратора открыли один и тот же день, первый изменил часы, а второй нажал «Сохранить» в старом окне. Без защиты вторая форма стёрла бы изменение. С ней сайт не сохранит форму и попросит открыть её заново. В `Stored` перечислены значения, которые нужно сравнить, а `opened_field()` в шаблоне их запоминает

Страница — `modules/hours/templates/admin/short_days.html.twig`:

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

`@Theme/_table.html.twig` рисует поиск, заголовки и номера страниц, а вы — одну строку. Ячейки идут в том же порядке, что и колонки в контроллере. `@Theme/_row_actions.html.twig` добавляет кнопки с карандашом и корзиной. Перед удалением кнопка с корзиной задаёт вопрос из `confirm`.

Окно с формой — `modules/hours/templates/admin/_short_day.html.twig`:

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

### 6. Покажите дни посетителям

В файле `modules/hours/src/HoursItems.php` добавьте страницу в меню админки:

```php
Area::Admin => [
    new MenuItem(DayOffController::PAGE, t('hours.title'), 350, icon: 'calendar'),
    new MenuItem(ShortDayController::LIST, t('hours.short_day.title'), 351, icon: 'clock'),
],
```

В файле `modules/hours/src/Controller/HoursController.php` передайте ближайшие дни на страницу сайта:

```php
public function page(HoursSettings $settings, ShortDayRepository $days): Response
{
    return $this->render('@Hours/page.html.twig', ['hours' => $settings, 'short_days' => $days->upcoming()]);
}
```

И покажите их в `modules/hours/templates/page.html.twig`, под часами работы:

```twig
{% for day in short_days %}<p class="short-day">{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}</p>{% endfor %}
```

Тексты:

| Ключ | Текст |
|---|---|
| `hours.short_day.title` | Сокращённые дни |
| `hours.short_day.add` | Добавить день |
| `hours.short_day.day` | День |
| `hours.short_day.hours` | Часы работы |
| `hours.short_day.notice` | {day, date, ::MMMMd}: {hours} |
| `hours.short_day.confirm` | Удалить {day, date, ::MMMMd}? |
| `hours.short_day.saved` | День сохранён |
| `hours.short_day.dropped` | День удалён |
| `hours.short_day.taken` | Этот день уже есть в списке |
| `hours.short_day.unfilled` | Укажите день и часы работы, не длиннее {length} символов |

Откройте в меню админки «Сокращённые дни» и добавьте 31 декабря с часами `10:00–15:00`. День появится в списке и на странице `http://127.0.0.1:8080/hours`. Добавьте тот же день ещё раз, и окно ответит: «Этот день уже есть в списке».

### 7. Укажите пакеты и напишите тест

Допишите новые пакеты в `require` файла `modules/hours/composer.json` и запустите `composer update acme/hours`:

```json
"ext-mbstring": "*",
"doctrine/dbal": "^4.5",
"doctrine/doctrine-bundle": "^3.3",
"doctrine/migrations": "^3.9",
"doctrine/persistence": "^4.2",
```

Создайте файл `modules/hours/tests/ShortDaysTest.php`:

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

`assertStaleFormRefused()` открывает форму, изменяет запись в другом окне и проверяет, что первая форма не сохранилась. Передайте методу адрес формы, функцию, которая возвращает поля формы, и имя текстового поля.

Добавьте в набор и [тест миграций](../module-development.ru.md#тесты): он не пройдёт, если вы изменили сущность и забыли про миграцию.

### Что ещё умеет список

- Отборы. `Filter::select('status', t('hours.status.any'), ['new' => t('hours.status.new')])->on('d.status')` добавляет выпадающий список и отбирает записи по полю `d.status`. `Filter::cases()` берёт варианты из enum с интерфейсом `AdzerCMS\Contracts\Ui\Titled`, `Filter::tabs()` показывает их вкладками над списком
- Числа на вкладках. `Filter::tabs('status', t('hours.status.new'), ['closed' => t('hours.status.closed')], ['' => 3, 'closed' => 12], alert: '')` ставит число записей в кружок после подписи вкладки. Числа идут по значению варианта, у первой вкладки ключ пустой. `alert` называет вкладку, у которой число больше нуля красное, например записи из счётчика меню
- Отборы пустого списка. Список без записей прячет поиск и отборы с `on()`. Если вариант отбора показывает записи, которых по умолчанию в списке нет, например закрытые, не вызывайте `on()`: прочитайте вариант через `$table->value('status')` и сузьте запрос сами, тогда отбор останется на месте
- Узкий экран. `Column::of(…)->aside()` скрывает колонку на телефоне. Добавьте такой же класс её ячейке: `<td class="{{ table.aside('hours') }}">`. Если без скрытого значения строку не выбрать, повторите его под именем записи: `<span class="show-sm">{{ badge(row.status) }}</span>` видно, только пока колонка скрыта
- Два списка на странице. Дайте второму имя `id: 'archive'`, и порядок и страница у каждого списка будут свои. Заголовок над списком — `{% embed '@Theme/_table.html.twig' with {heading: 'hours.archive'} %}`
- Список во вкладке. Передайте параметры вкладки в `sticky:`, например `sticky: ['tab' => 'days']`, иначе щелчок по заголовку откроет первую вкладку
- Части списка на странице, где вкладки уже есть. Возьмите вместо `Filter::tabs()` отбор `Filter::choice('status', ['new' => t('hours.status.new'), 'closed' => t('hours.status.closed')], 'new', counts: ['new' => 3, 'closed' => 12])`, и ряд вкладок на странице останется один. Третий аргумент — вариант, выбранный сначала, числа стоят в скобках после вариантов. Выбранный вариант читайте через `$filter->pick($table->value('status'))`
- Другое число строк на странице: `size: 20`
- Данные не из вашей базы, например ответ внешнего сервиса. Опишите колонки через `Column::live('name', t('hours.name'), static fn (array $row): string => $row['name'])`, добавьте в `Table::of()` аргумент `live: true`, а строки получите из `$table->rows($rows)`. Сайт сам найдёт, отсортирует и разделит на страницы строки массива
- Порядок, который администратор задаёт перетаскиванием. Сущность реализует `AdzerCMS\Core\Ui\Placed`, список получает `order: Order::of(…)`, а контроллер сохраняет новый порядок через `Order::place()`. Рабочий пример — этапы заявок: [список](../../packages/leads/src/StageTab.php), [контроллер](../../packages/leads/src/Controller/Admin/StageController.php), [шаблон](../../packages/leads/templates/admin/_stages.html.twig)

## Покажите, кто изменил запись

Кто из администраторов сократил день, покажет раздел «Журнал» в админке: в каждой строке — дата, администратор, запись, поле и его значение до и после правки. Чтобы туда попадали ваши записи, отметьте их сущность:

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

- `hours.journal.day` — ключ перевода, его текст администратор видит в колонке «Раздел». Добавьте текст и для каждого свойства, например `hours.journal.day.hours`. Без него журнал показывает имя свойства. Если текст для поля уже есть в форме, укажите его ключ: `#[Journaled('hours.journal.day', labels: ['hours' => 'hours.short_day.hours'])]`
- `journalName()` возвращает имя записи в журнале. Имя остаётся там и после удаления записи
- Журнал хранит правки администраторов. С `#[Journaled('hours.journal.day', everyone: true)]` он хранит ещё и правки покупателей и заданий по расписанию
- Поставьте `#[Observed]` из того же пространства имён на свойство, которое сайт меняет сам, например счётчик или время последней проверки: его изменения в журнал не попадут
- Поставьте `#[Concealed]` на свойство с паролем или ключом: журнал покажет, что значение изменилось, но само значение не покажет
- Действие, которое не меняет ни одного свойства, например перезапуск сервера, попадает в журнал через отдельное свойство: `#[ORM\Column(type: ActType::NAME, nullable: true)] private ?Act $lastAct = null`, оба класса лежат в `AdzerCMS\Core\Journal`. Записывайте его при каждом действии: `$this->lastAct = new Act('hours.act.restart', 'nginx')`. Первый аргумент — ключ перевода, в который подставляется `{subject}`, второй — имя или тоже ключ. Одно и то же действие, выполненное дважды, даёт две строки журнала
- Чтобы показать правки одной записи на её странице, вызовите `history()` из `AdzerCMS\Core\Journal\JournalRows` с классом и ID записи. Он найдёт и правки, сделанные до переименования записи. Рабочий пример — [вкладка «История»](../../packages/admin/src/UserHistory.php) пользователя

Сайт пишет в журнал, когда Doctrine сохраняет сущность. Запрос `UPDATE` на DQL или SQL идёт мимо журнала.

## Измените таблицу позже

Чтобы администратор записывал и причину, по которой день сокращён, добавьте в сущность свойство:

```php
#[ORM\Column(length: 255, nullable: true)]
private ?string $note = null;
```

Затем сгенерируйте новую миграцию, как в разделе [«Создайте таблицу»](#2-создайте-таблицу), и добавьте колонку в её методе `up()`:

```php
$days = $this->sm->introspectTableByUnquotedName('hours_short_day');
$noted = $days->edit()
    ->addColumn(Column::editor()->setUnquotedName('note')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create())
    ->create();

foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($days, $noted)) as $sql) {
    $this->addSql($sql);
}
```

- После коммита миграцию не меняйте. Сайт, который её уже применил, не выполнит её снова, и таблица на нём разойдётся с сущностью. Хук `pre-commit` такую правку не пропустит
- Если меняется только код миграции, а SQL остаётся прежним, например после обновления библиотеки, назовите файл при коммите: `ADZERCMS_MIGRATION_EDIT='modules/hours/migrations/Version20261224105113.php' git commit`. Несколько файлов перечислите через пробел
- Меняйте только таблицы своего модуля, это хук тоже проверяет. Если вы передаёте таблицу другому модулю, без которого ваш не работает, напишите миграцию в своём модуле и назовите файл в `ADZERCMS_MIGRATION_HANDOVER`
- Пространство имён модуля можно переименовать, а миграцию — перенести в другой модуль. Номер миграции не меняйте, а прежнее пространство имён назовите в бандле модуля, где она лежит теперь, иначе сайт выполнит её второй раз. Это хук тоже проверяет

  ```php
  public static function formerMigrations(): array
  {
      return ['Acme\Timetable\Migrations'];
  }
  ```

## Переведите тексты записи

Если сайт открывается ещё и на английском, по своему адресу из [`SITE_ZONES`](../installation.ru.md#дополнительные-настройки), администратор впишет пояснение к сокращённому дню и по-английски.

Назовите в сущности тексты, которые нужно переводить. `TranslatedRecord` и `TranslatedTexts` лежат в `AdzerCMS\Core\Site`:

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

`translated()` возвращает имена текстов и наибольшую длину каждого, `null` — если длина любая. `translation()` возвращает текст на языке того адреса, на котором находится посетитель, или `null`, если перевода ещё нет.

Переводы хранятся в колонке `translations` той же таблицы. Добавьте её миграцией:

```php
->addColumn(Column::editor()->setUnquotedName('translations')->setTypeName(Types::JSON)->setNotNull(false)->create())
```

В форме поставьте поля перевода сразу после пояснения:

```twig
{% include '@Theme/_translations.html.twig' with {
    field: 'note',
    label: 'hours.short_day.note',
    limit: constant('Acme\\Hours\\Entity\\ShortDay::NOTE'),
    translations: record ? record.translations : {},
} only %}
```

И сохраните то, что ввёл администратор. `$languages` — сервис `AdzerCMS\Core\Site\RecordLanguages`:

```php
$translations = $languages->sent(ShortDay::class, $request->request->all()['translations'] ?? null);
$refusals = $languages->refusals(ShortDay::class, $translations);
if ([] === $refusals) {
    $record->translate($translations);
}
```

Теперь форма спрашивает пояснение дважды: на языке сайта и на английском. Админка всегда показывает само пояснение, перевод видят только посетители английского адреса.

- Поля появляются, только если у какого-то адреса из `SITE_ZONES` язык не такой, как у сайта
- Аргумент `rows: 6` вместо `limit` рисует большое поле, для длинного текста
- `refusals()` находит слишком длинные переводы. Передайте её ответ в шаблон как `refusals`, и администратор увидит причину под полем
- Добавьте `$record->getTranslations()` в значения `Stored`. Иначе два администратора, которые правят один день, сотрут переводы друг друга
- Читайте тексты методами сущности. Запрос, который выбирает саму колонку, например `SELECT d.note`, вернёт пояснение без перевода

## Выполняйте код по расписанию

Прошедшие дни в таблице не нужны. Пусть их каждую ночь удаляет консольная команда, `modules/hours/src/Command/ShortDaysCommand.php`:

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

Допишите в `require` модуля `"symfony/console": "7.4.*"` и запустите команду вручную: `APP_ENV=dev bin/console hours:short-days`. Она ответит `short days removed: 0`.

В `Scheduled` указано время в формате cron, здесь это каждая ночь, 3:20 по часовому поясу PHP. Владельцу сайта ничего менять не нужно: [планировщик](../maintenance.ru.md#планировщик) сайта найдёт команду сам.

- Планировщик запускает команду без аргументов, поэтому не делайте ни один из них обязательным
- Если команда ещё работает, когда снова подошло её время, планировщик пропустит этот запуск. Своя блокировка не нужна
- Команда, которая раздаёт долгую работу нескольким процессам, задержит следующие запуски до конца самого долгого из них. Объявите её как `#[Scheduled('*/2 * * * *', concurrent: true)]`: планировщик запустит её в каждый срок, а число одновременных процессов ограничьте своей блокировкой
- Если сервер в эту минуту был выключен, запуск позже не повторится. Пишите команду так, чтобы следующий запуск доделал работу. Команда из примера удаляет все прошедшие дни, а не только вчерашний
- `Command::FAILURE` возвращайте, только если работа не удалась: планировщик сохраняет код выхода для [мониторинга](../maintenance.ru.md#планировщик) сайта. Если делать нечего или администратор ещё не заполнил настройки модуля, возвращайте `Command::SUCCESS`

## Дайте владельцу вставлять значения в тексты

Владелец пишет часы работы в подвале сайта, на странице «Контакты» и в ответе базы знаний. Когда часы меняются, все эти тексты приходится править. Дайте владельцу значение, и сайт сам подставит в каждое место текущие часы, `modules/hours/src/HoursValues.php`:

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

Откройте «Настройки», «Фирменный стиль» и впишите в поле «Подвал сайта»:

```text
Мы работаем: {{hours.schedule}}. [Подробнее]({{hours.page}})
```

В подвале сайта появятся часы из настроек. Все значения перечислены под полем, в списке «Значения для вставки в текст». Если владелец ошибётся в имени, сайт не сохранит текст и назовёт неизвестное значение.

- Имя состоит из имени модуля строчными буквами и ключа из `values()`
- Значением может быть строка, число или список. Список сайт выводит через запятую
- Возвращайте только то, что можно показать любому посетителю: текст открыт для всех
- Адреса делайте полными: личный кабинет может открываться на другом домене, и короткий адрес там не сработает. Если страницу можно закрыть в настройках, возвращайте её адрес, только пока она открыта

Значения работают в каждом поле типа `Type::Markup`, и в вашем модуле тоже, если шаблон выводит поле с фильтром `markup`.

## Выберите тексты, которые может менять владелец

В разделе «Справочники», на вкладке «Перевод», администратор может изменить любой текст сайта, вплоть до кнопок админки. Если вы делаете сайт для заказчика, оставьте ему только тексты публичных страниц, `modules/hours/src/OwnerTexts.php`:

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

Этот интерфейс принадлежит админке, поэтому допишите в `require` модуля `"adzercms/admin": "^1.0"`.

- Сайт вызывает `place()` для каждого текста и передаёт файл, в котором он лежит, например `messages`, и ключ. Верните `null`, и текст исчезнет из списка, а по прямому адресу его тоже нельзя будет изменить
- `label` администратор видит в колонке «Где показан». Вместе с `route` это ссылка на страницу, параметры адреса передайте в `parameters`
- Тексты с фигурными скобками, например `Удалить {day}?`, в список не попадают: ошибка в скобках сломала бы страницу
- Тексты, которые вписаны в настройках, остаются в списке в любом случае

На сайте действует один такой класс. Положите его в модуль, который делаете для этого сайта, а не в модуль для публикации: класс скрывает тексты и всех остальных модулей.
