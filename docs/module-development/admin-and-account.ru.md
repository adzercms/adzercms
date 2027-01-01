# Страницы в админке и личном кабинете

[English](admin-and-account.md) | Русский

Инструкция по добавлению страниц модуля в админку и личный кабинет и его данных на готовые страницы: в сводку, список пользователей, на главную страницу клиента. Нужны знание PHP и Symfony и модуль `Hours` из инструкции [«Свой модуль»](../module-development.ru.md).

Пример — выходной день: администратор объявляет его кнопкой, посетители и клиенты видят объявление на сайте.

## Добавьте страницу в админку

### 1. Сохраните выходной

Замените файл `modules/hours/src/HoursSettings.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class HoursSettings implements Owner
{
    private const LINES = 'hours.lines';
    private const DAY_OFF = 'hours.day_off';

    public function __construct(private Settings $settings, private EntityManagerInterface $em)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::LINES, t('hours.setting.lines'), Type::Lines), $this->dayOffField()];
    }

    /** @return list<string> */
    public function lines(): array
    {
        return $this->settings->lines(self::LINES);
    }

    public function dayOff(): ?\DateTimeImmutable
    {
        $day = $this->settings->get(self::DAY_OFF);

        return $this->past($day) ? null : new \DateTimeImmutable($day);
    }

    public function close(string $day): ?Refusal
    {
        if ($this->past($day)) {
            return new Refusal(t('hours.day_off.past'));
        }

        $refusal = $this->settings->save($this->dayOffField(), $day);
        $this->em->flush();

        return $refusal;
    }

    public function open(): void
    {
        $this->settings->clear($this->dayOffField());
        $this->em->flush();
    }

    private function past(string $day): bool
    {
        return $day < now()->format('Y-m-d');
    }

    private function dayOffField(): Field
    {
        return new Field(self::DAY_OFF, t('hours.setting.day_off'), Type::Date);
    }
}
```

- `close()` сохраняет выходной, `open()` отменяет его. `Settings::save()` и `Settings::clear()` только готовят изменение, в базу данных его записывает `flush()`
- `Refusal` — это ответ с причиной, по которой день нельзя сохранить. Чуть позже вы покажете эту причину администратору
- Когда день прошёл, `dayOff()` возвращает `null`, и объявление само исчезает с сайта

### 2. Покажите выходной посетителям

На сайте, в админке и в личном кабинете будет показано одно и то же, поэтому вынесите это в отдельный шаблон `modules/hours/templates/_hours.html.twig`:

```twig
{% if hours.dayOff %}<p class="flash">{{ 'hours.day_off.notice'|trans({day: hours.dayOff}) }}</p>{% endif %}
<ul>
    {% for line in hours.lines %}<li>{{ line }}</li>{% endfor %}
</ul>
```

В файле `modules/hours/templates/page.html.twig` замените этим шаблоном список, от `<ul>` до `</ul>`:

```twig
{% include '@Hours/_hours.html.twig' %}
```

### 3. Напишите контроллер

Создайте файл `modules/hours/src/Controller/Admin/DayOffController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller\Admin;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\Fragment;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/hours')]
#[IsGranted(Role::ADMIN)]
final class DayOffController extends AbstractController
{
    public const PAGE = 'hours_admin';

    public function __construct(private readonly HoursSettings $settings)
    {
    }

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(): Response
    {
        return $this->render('@Hours/admin/hours.html.twig', ['hours' => $this->settings]);
    }

    #[Route('/day-off', name: 'hours_admin_day_off', methods: ['GET', 'POST'])]
    public function dayOff(Request $request): Response
    {
        $day = $request->request->getString('day');
        $refusal = null;

        if ($request->isMethod('POST')) {
            $refusal = $this->settings->close($day);
            if (null === $refusal) {
                $this->addFlash('success', t('hours.day_off.saved'));

                return Fragment::go($this->generateUrl(self::PAGE));
            }
        }

        return $this->render('@Hours/admin/_day_off.html.twig', ['day' => $day, 'refusal' => $refusal]);
    }

    #[Route('/open', name: 'hours_admin_open', methods: ['POST'])]
    public function open(): Response
    {
        $this->settings->open();
        $this->addFlash('success', t('hours.day_off.cancelled'));

        return $this->redirectToRoute(self::PAGE);
    }
}
```

- `#[IsGranted(Role::ADMIN)]` пускает только администраторов. Сам адрес, который начинается с `/admin`, ничего не защищает: без атрибута страницу откроет любой посетитель
- `page()` показывает страницу, `dayOff()` показывает окно с формой и принимает эту форму, `open()` отменяет выходной
- `Fragment::go()` закрывает окно и открывает страницу. Обычное перенаправление здесь не подходит: страница открылась бы внутри окна
- `addFlash()` показывает сообщение в углу следующей страницы. Виды сообщений — `success`, `warning` и `error`

### 4. Нарисуйте страницу и окно

Шаблон страницы — `modules/hours/templates/admin/hours.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.title'|trans }}{% endblock %}

{% block actions %}
    {% if hours.dayOff %}
        <form method="post" action="{{ path('hours_admin_open') }}" data-confirm="{{ 'hours.day_off.confirm'|trans }}">
            {{ csrf_field() }}
            <button type="submit">{{ 'hours.day_off.cancel'|trans }}</button>
        </form>
    {% else %}
        <button type="button" data-record="{{ path('hours_admin_day_off') }}">{{ 'hours.day_off.announce'|trans }}</button>
    {% endif %}
{% endblock %}

{% block page %}{% include '@Hours/_hours.html.twig' %}{% endblock %}
```

Шаблон окна — `modules/hours/templates/admin/_day_off.html.twig`:

```twig
{% import '@Theme/_refusal.html.twig' as refusals %}

{% include '@Theme/_modal_header.html.twig' with {title: 'hours.day_off.announce'|trans} only %}

<div class="modal-body">
    {% if refusal %}{{ refusals.reason(refusal) }}{% endif %}
    <form hx-post="{{ path('hours_admin_day_off') }}" hx-target="#record">
        {{ csrf_field() }}
        <div class="fields">
            <label>{{ 'hours.setting.day_off'|trans }}
                <input type="date" name="day" value="{{ day }}" required>
            </label>
        </div>
        <button type="submit">{{ 'core.action.save'|trans }}</button>
    </form>
</div>
```

- `@Theme/panel.html.twig` рисует шапку, меню и заголовок. Блок `actions` — место для кнопок справа от заголовка
- `data-record` открывает указанный адрес в окне поверх страницы. В шаблоне окна только его содержимое, без шапки и меню сайта
- `hx-post` вместе с `hx-target="#record"` отправляет форму и показывает ответ в том же окне. Если администратор выберет прошедший день, окно останется открытым и покажет причину
- `data-confirm` задаёт вопрос перед отправкой формы
- `csrf_field()` нужен в каждой форме с методом `POST`, иначе сайт ответит ошибкой 403

### 5. Добавьте страницу в меню

Создайте файл `modules/hours/src/HoursItems.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\Admin\DayOffController;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;

use function Symfony\Component\Translation\t;

final readonly class HoursItems implements Menu
{
    public function items(Area $area): array
    {
        return match ($area) {
            Area::Admin => [new MenuItem(DayOffController::PAGE, t('hours.title'), 350, icon: 'calendar')],
            Area::Cabinet => [],
        };
    }
}
```

Сайт вызывает `items()` дважды: для меню админки, `Area::Admin`, и для меню личного кабинета, `Area::Cabinet`. Администратор видит оба меню.

### 6. Добавьте тексты

Добавьте эти ключи в оба файла перевода так же, как [в первом модуле](../module-development.ru.md#написать-тексты):

| Ключ | Текст |
|---|---|
| `hours.setting.day_off` | Выходной день |
| `hours.day_off.announce` | Объявить выходной |
| `hours.day_off.cancel` | Отменить выходной |
| `hours.day_off.confirm` | Отменить выходной? |
| `hours.day_off.notice` | {day, date, ::MMMMd} не работаем |
| `hours.day_off.past` | Этот день уже прошёл |
| `hours.day_off.saved` | Выходной объявлен |
| `hours.day_off.cancelled` | Выходной отменён |

Вместо `{day, date, ::MMMMd}` читатель увидит дату на своём языке: «31 декабря» или "December 31". Английские тексты есть в [английской версии](admin-and-account.md#6-add-the-texts) этой страницы.

### 7. Попробуйте

Откройте в меню админки «Часы работы» и нажмите «Объявить выходной». Сначала выберите вчерашний день: в окне появится «Этот день уже прошёл». Потом выберите будущий день. Окно закроется, а объявление о выходном появится и здесь, и на странице `http://127.0.0.1:8080/hours`.

Кнопку «Настройки» рядом с вашей добавляет сам сайт, она ведёт к настройкам вашего модуля.

В коде появились ещё три пакета. Допишите их в `require` файла `modules/hours/composer.json` и запустите `composer update acme/hours`:

```json
"doctrine/orm": "^3.7",
"symfony/clock": "7.4.*",
"symfony/security-http": "7.4.*",
```

### 8. Напишите тест

Создайте файл `modules/hours/tests/DayOffTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class DayOffTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    public function testVisitorSeesDayOffAnnouncedByAdministrator(): void
    {
        self::mockTime('2026-12-24');
        $this->admin();
        $this->post('/admin/hours/day-off', ['day' => '2026-12-31']);

        $page = $this->client->request('GET', '/hours');

        self::assertSame('We are closed on December 31', $page->filter('main .flash')->text());
    }
}
```

`admin()` создаёт администратора и входит на сайт, `post()` отправляет форму вместе со скрытым полем из `csrf_field()`. `mockTime()` задаёт дату для теста, поэтому он пройдёт в любом году.

## Добавьте страницу в личный кабинет

Страница для клиента отличается от страницы для администратора ролью и меню. Создайте файл `modules/hours/src/Controller/CabinetController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CabinetController extends AbstractController
{
    public const PAGE = 'hours_cabinet';

    #[Route('/cabinet/hours', name: self::PAGE, methods: ['GET'])]
    #[IsGranted(Role::USER)]
    public function page(HoursSettings $settings): Response
    {
        return $this->render('@Hours/cabinet/hours.html.twig', ['hours' => $settings]);
    }
}
```

`Role::USER` пускает всех, кто вошёл на сайт. Посетитель, который не вошёл, попадёт на страницу входа.

Шаблон — `modules/hours/templates/cabinet/hours.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.title'|trans }}{% endblock %}

{% block page %}{% include '@Hours/_hours.html.twig' %}{% endblock %}
```

В классе `HoursItems` верните для `Area::Cabinet` пункт меню вместо пустого списка:

```php
Area::Cabinet => [new MenuItem(CabinetController::PAGE, t('hours.title'), 650, icon: 'pin', bar: true)],
```

Если на странице есть что-то личное, например заказы или файлы, добавьте в метод контроллера аргумент `#[CurrentUser] User $user` и загружайте записи только этого клиента. Когда клиент открывает адрес чужой записи, отвечайте через `createNotFoundException()`.

## Настройте пункт меню

У `MenuItem` такие аргументы, обязательны только первые три:

- `route` — имя маршрута, который открывает пункт
- `label` — текст пункта
- `weight` — место в меню: пункт с меньшим весом стоит раньше. В админке вес «Сводки» — 0, «Пользователей» — 50, «Расширений» — 910, «Настроек» — 990. В личном кабинете вес «Главной» — 0, «Профиля» — 950
- `routes` — начала имён маршрутов. Пока открыта страница с таким именем, пункт остаётся выделенным. Например, с `['hours_admin']` пункт выделен на всех страницах, имена маршрутов которых начинаются с `hours_admin`
- `group` — своя группа для страниц внутри услуги вашего модуля. Пункты с одинаковым названием группы стоят вместе выше остальных и отделены полоской. Название на полоске видит администратор, а программа чтения с экрана произносит его всем. Без группы пункт встаёт в «Админку» или «Аккаунт», как пункты всех других модулей
- `section` — раздел админки из [`AdminSection`](../../packages/contracts/src/Ui/AdminSection.php), вкладкой которого станет страница, например `AdminSection::Nodes`. Пункт уходит из меню: страница открывается вкладкой под заголовком раздела, а её число прибавляется к числу раздела. Если модуль раздела не установлен, пункт остаётся в меню. На странице, в адресе которой есть параметры, например на странице записи, этих вкладок нет. Ряд вкладок у страницы один, поэтому страницу со своими вкладками оставьте в меню
- `tab` — текст вкладки в разделе, если он отличается от текста пункта
- `count` — число рядом с текстом, например количество новых заявок. Ноль сайт не показывает
- `dialog` — при значении `true` адрес открывается в окне, а не страницей
- `icon` — значок. Задайте его каждому пункту: в свёрнутом боковом меню остаются только значки, а текст пункта становится подсказкой. Имена значков перечислены в файле [`packages/theme/templates/_icons.html.twig`](../../packages/theme/templates/_icons.html.twig)
- `bar` — при значении `true` пункт попадает в панель внизу экрана, которую клиент видит на телефоне. Панель появляется, когда таких пунктов хотя бы два
- `value` — текст в конце пункта, например баланс клиента
- `parameters` и `fragment` — параметры маршрута и якорь на странице. Они работают только в меню публичного сайта

Значок и название пункта администратор меняет в разделе «Настройки», на странице «Меню». Если ваш модуль возвращает часть пунктов не всем, например только владельцам услуги, администратор без этой услуги на странице их не увидит. Добавьте классу интерфейс [`AdzerCMS\Contracts\Ui\MenuCatalog`](../../packages/contracts/src/Ui/MenuCatalog.php) и верните из `catalog()` все пункты: этот метод вызывает только страница «Меню», в меню человека стоят пункты из `items()`.

Для меню публичного сайта подходит тот же `MenuItem`, но возвращает его класс с интерфейсом `SiteSections`, например `HoursLink` из первого модуля. Значок и число там тоже видны, а `group`, `section`, `dialog`, `value` и `bar` не используются. С помощью `parameters` и `fragment` модуль может добавить несколько ссылок на разные части одной страницы.

## Добавьте вкладку на страницу сайта

Чтобы администратор видел часы работы прямо в сводке, создайте файл `modules/hours/src/HoursTab.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class HoursTab implements Tabs
{
    public function __construct(private HoursSettings $settings)
    {
    }

    public function page(): string
    {
        return self::ADMIN_DASHBOARD;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab('hours', t('hours.title'), 500)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => '@Hours/_hours.html.twig', 'context' => ['hours' => $this->settings]];
    }
}
```

- `page()` возвращает страницу, на которой появится вкладка:
  - `ADMIN_DASHBOARD` — «Сводка» в админке
  - `ADMIN_USER` — страница пользователя в админке
  - `ADMIN_REFERENCES` — «Справочники» в админке
  - `CABINET_HOME` — главная страница клиента. Если вкладка всего одна, клиент видит её содержимое без ряда вкладок
- `tabs()` перечисляет вкладки: ключ, текст, вес и, если нужно, число рядом с текстом. Сайт вызывает этот метод при каждом открытии страницы, поэтому содержимое вкладки здесь не загружайте. Начинайте ключ с имени модуля: из-за двух вкладок с одинаковым ключом страница не откроется
- `tab()` возвращает шаблон открытой вкладки и переменные для него. Для `CABINET_HOME` можно вернуть и `actions` — кнопки рядом с заголовком, например `[['href' => '/hours/new', 'label' => t('hours.add')]]`
- `routes` вкладки `CABINET_HOME` перечисляет начала имён маршрутов, которые открывают её строки: на этих страницах в меню останется выделен пункт главной. Раздел со своими вкладками или настройками добавляйте пунктом меню, а не вкладкой
- `$subject` — ID пользователя. Для `ADMIN_USER` это пользователь, чья страница открыта, для `CABINET_HOME` — сам клиент. На остальных страницах здесь `null`
- `$sticky` — параметры адреса, с которыми открыта ваша вкладка. Если во вкладке есть ссылки, которые сортируют или листают список, добавьте `$sticky` к их параметрам, иначе такая ссылка откроет первую вкладку. Имя маршрута для этих ссылок возвращает `AdminEntry::Dashboard->route()`, на странице пользователя — `AdminEntry::User->route()`

## Покажите блок на странице сайта

Чтобы клиент узнал о выходном сразу после входа, покажите объявление на главной странице кабинета. Создайте файл `modules/hours/src/DayOffNotice.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Ui\Fragment;

final readonly class DayOffNotice implements Fragment
{
    public function __construct(private HoursSettings $settings)
    {
    }

    public function place(): string
    {
        return self::CABINET_HOME;
    }

    public function fragment(?int $subject): ?array
    {
        $day = $this->settings->dayOff();

        return null === $day ? null : ['template' => '@Hours/_day_off_notice.html.twig', 'context' => ['day' => $day]];
    }
}
```

Шаблон — `modules/hours/templates/_day_off_notice.html.twig`:

```twig
<p class="flash">{{ 'hours.day_off.notice'|trans({day: day}) }}</p>
```

Когда показывать нечего, верните из `fragment()` значение `null`. В аргументе `$subject` приходит ID пользователя, чья страница открыта, или `null`, если страница не относится к пользователю.

Метод `place()` возвращает место блока. В личном кабинете:

- `CABINET_LANDING` — верх страницы, которую клиент видит сразу после входа, для объявлений, которые нельзя пропустить
- `CABINET_HOME` — верх главной страницы
- `CABINET_PROFILE` — «Профиль», вкладка «Контакты», под контактами
- `CABINET_REGISTER` — над формой регистрации

В админке:

- `ADMIN_DASHBOARD` — плитка с числом вверху «Сводки», `<div class="stat-card"><span class="stat-value">12</span><span class="stat-label">Заявки</span></div>`
- `ADMIN_DASHBOARD_ACTIONS` — кнопки рядом с заголовком «Сводка»
- `ADMIN_USER` — строка в разделе «Информация» на странице пользователя, `<div class="info-item"><span class="info-label">Договор</span><span class="info-value">№ 15</span></div>`
- `ADMIN_SETTINGS_MODULE.'hours'` — под настройками модуля, `hours` — имя модуля строчными буквами. Если настроек у модуля нет, благодаря этому блоку в «Настройках» появится его страница
- `ADMIN_SETTINGS.'mail'` — под общими настройками. Имена этих страниц перечислены в [`AdzerCMS\Contracts\Setting\Page`](../../packages/contracts/src/Setting/Page.php)

Сразу на многих страницах:

- `HEADER` — шапка админки и личного кабинета, перед колокольчиком и логином
- `TOP` — заменяет шапку и боковое меню, если владелец сайта выбрал в фирменном стиле расположение меню «Сверху»
- `SITE_HERO` — блок «Первый экран» на страницах публичного сайта, если включён модуль `Pages`
- `HEAD` — внутри `<head>` каждой страницы сайта, для стилей, скриптов и метатегов
- `END` — конец каждой страницы сайта, для окон, которые открываются поверх любой страницы

У других модулей есть свои места. Например, в магазине можно добавить блок [на страницу товара, корзины или заказа](../../packages/shop/docs/extending.ru.md#страницы).

## Откройте кабинет на своей странице

По умолчанию после входа клиент попадает на главную страницу кабинета. Чтобы вместо неё открывалась страница вашего модуля, реализуйте интерфейс [`AdzerCMS\Contracts\Ui\Landing`](../../packages/contracts/src/Ui/Landing.php):

- `leads()` сообщает, открывает ли модуль кабинет вообще. Если метод возвращает `true`, пункт «Главная» переходит в группу меню «Аккаунт»
- `landing()` получает ID клиента и возвращает маршрут страницы и его параметры. Чтобы открылась главная страница, верните `null`
- `group()` получает ID клиента и возвращает группу меню с разделами вашего модуля. Другие модули ставят свои пункты рядом с вашими разделами: например, «Домены» идут следом за «Сайтами» хостинга. Если таких разделов у клиента нет, верните `null`

Покажите вверху своей страницы блоки `CABINET_LANDING`: `{% for part in fragments('cabinet.landing', app.user.id) %}{% include part.template with part.context only %}{% endfor %}`.

## Добавьте кнопку «Изменить» на страницу сайта

Администратор, который открывает публичный сайт, видит над ним панель: ссылки на разделы админки, а на странице с одной записью — ещё и кнопку «Изменить». На странице товара кнопка открывает этот товар в админке. Чтобы со страницы с часами работы администратор сразу перешёл к часам в админке, создайте файл `modules/hours/src/HoursEditor.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\Admin\DayOffController;
use Acme\Hours\Controller\HoursController;
use AdzerCMS\Contracts\Ui\PageEditor;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class HoursEditor implements PageEditor
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function address(string $route, array $parameters): ?string
    {
        return HoursController::PAGE === $route ? $this->urls->generate(DayOffController::PAGE) : null;
    }
}
```

Откройте `/hours` администратором: «Изменить» — первая кнопка панели.

Сайт вызывает `address()` на каждой публичной странице, которую открывает администратор. В `$route` приходит имя маршрута этой страницы, в `$parameters` — параметры из её адреса, например `id`. Верните адрес страницы в админке, а для страниц других модулей и для страницы, на которой изменять нечего, — `null`.

## Добавьте колонку в список пользователей

Чтобы в списке пользователей было видно, кто давно не заходил на сайт, создайте файл `modules/hours/src/LastLogin.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Ui\Cell;
use AdzerCMS\Contracts\Ui\Column;
use AdzerCMS\Contracts\Ui\Columns;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class LastLogin implements Columns
{
    private const KEY = 'hours_last_login';

    public function __construct(private UserRepository $users, private TranslatorInterface $translator)
    {
    }

    public function listing(): string
    {
        return self::ADMIN_USERS;
    }

    public function columns(): array
    {
        return [new Column(self::KEY, t('hours.last_login'), static fn (string $user): string => \sprintf(
            'SELECT login.lastLoginAt FROM %s login WHERE login.id = %s',
            User::class,
            $user,
        ))];
    }

    public function cells(array $subjects): array
    {
        $cells = [];
        foreach ($this->users->findBy(['id' => $subjects]) as $user) {
            if (null !== $user->getLastLoginAt()) {
                $cells[(int) $user->getId()] = [self::KEY => new Cell($this->translator->trans('core.moment.day', ['at' => $user->getLastLoginAt()]))];
            }
        }

        return $cells;
    }

    public function search(string $term): array
    {
        return [];
    }
}
```

В файлы перевода добавьте ключ `hours.last_login` с текстом «Последний вход», а в `require` модуля — `"symfony/translation-contracts": "^3.7"`.

- `columns()` перечисляет колонки. Функция в `Column` возвращает запрос DQL со значением колонки для одного пользователя, и по этому значению сайт сортирует список, когда администратор нажимает на заголовок. Если значений нет в базе данных, верните вместо запроса список ID пользователей от меньшего значения к большему: пользователи не из списка считаются наименьшими. Сайт вызывает функцию, только когда сортирует по этой колонке. Чтобы на узком экране колонка скрывалась, передайте `secondary: true`
- `cells()` получает сразу ID всех пользователей на странице и возвращает ячейки. Загрузите данные для всех одним запросом
- `search()` получает текст из поля поиска и возвращает ID пользователей, которых вы по нему нашли, например по номеру договора. Сайт добавит их к своим результатам
- `Cell` — текст ячейки. С положительным `sign` он зелёный, с отрицательным — красный, со `strong` — жирный. `note` добавляет примечание в скобках, `warning` — значок с пояснением

## Добавьте пункт в меню пользователя

Кнопка «⋯» в списке пользователей открывает меню с действиями над пользователем. Чтобы администратор переходил оттуда на вкладку, которую ваш модуль добавил на страницу пользователя, реализуйте в классе вкладки [`AdzerCMS\Contracts\Ui\RecordMenu`](../../packages/contracts/src/Ui/RecordMenu.php):

```php
public function record(): string
{
    return self::USER;
}

public function items(): array
{
    return [new RecordItem(RecordGroup::Record, t('hours.visits'), 300, AdminEntry::User->route(), ['tab' => 'visits'])];
}
```

- `RecordGroup::Record` ставит пункт рядом с «Изменить», `RecordGroup::Related` — рядом с «Войти под пользователем»
- `300` — вес: пункты с меньшим весом стоят выше
- Последние два аргумента — маршрут и его параметры. ID пользователя сайт добавит сам параметром `id`
- `items()` не знает, чьё это меню, поэтому у всех пользователей пункты одинаковые

## Ссылки на страницы админки и личного кабинета

Владелец сайта может заменить и админку, и личный кабинет другими модулями, и тогда имена их маршрутов изменятся. Поэтому модуль не пишет эти имена сам, а `vendor/bin/adzercms-check` сообщит об ошибке, если найдёт такое имя. В шаблоне используйте функции `admin()` и `cabinet()`:

```twig
{% set profile = cabinet('profile') %}
{% if profile %}<a href="{{ profile }}">{{ 'hours.profile'|trans }}</a>{% endif %}
```

Если личного кабинета на сайте нет, функция вернёт `null`, поэтому проверьте адрес, прежде чем показывать ссылку.

В коде PHP то же самое делает `AdzerCMS\Core\Ui\Entries`:

```php
$this->entries->url(AdminEntry::User, ['id' => $user->getId()]);
```

Для ссылки в письме передайте `absolute: true`, и в адресе будет домен.

- Страницы админки перечислены в [`AdminEntry`](../../packages/contracts/src/Ui/AdminEntry.php): `dashboard`, `users`, `modules`, `references`, `user` с параметром `id` и `module_settings` с параметром `key`, это имя модуля строчными буквами
- Страницы личного кабинета перечислены в [`CabinetEntry`](../../packages/contracts/src/Ui/CabinetEntry.php): `home`, `profile`, `contacts`, `security`, `login`, `register` и другие

Для ссылок на страницы своего модуля ничего особенного не нужно: используйте `path()` и `generateUrl()`, как в любом приложении на Symfony.
