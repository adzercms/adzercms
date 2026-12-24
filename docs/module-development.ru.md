# Свой модуль

[English](module-development.md) | Русский

Если на сайте не хватает функции, её можно добавить своим модулем, а код AdzerCMS не трогать. Это руководство для разработчика, который знает PHP и Symfony. Пройдите первый раздел по шагам, и у вас будет работающий модуль: администратор впишет в настройках часы работы компании, а посетители увидят их на странице сайта.

## Первый модуль

Понадобится сайт AdzerCMS на вашем компьютере. Если сайта ещё нет, [установите его](installation.ru.md#сайт-на-своём-компьютере). Все команды запускайте в каталоге сайта.

### 1. Создайте модуль из шаблона

```sh
composer create-project adzercms/module-skeleton modules/hours --stability=dev --no-install
```

Команда задаст несколько вопросов. Ответьте так:

- `Package name` — `acme/hours`. Это имя пакета Composer: до косой черты стоит ваша компания, после неё — модуль
- `Namespace` и `Bundle class` — нажмите Enter, чтобы согласиться на `Acme\Hours` и `HoursBundle`
- `Module title, in English` — `Opening hours`, `Module title, in Russian` — `Часы работы`. Название администратор увидит в настройках
- `What the module does, in English` — `Shows the opening hours on a page of the site`, `What the module does, in Russian` — `Показывает часы работы на странице сайта`. Этот текст администратор увидит в списке расширений

В каталоге `modules/hours` появится модуль, который уже работает, но пока ничего не делает. Если вы прервали вопросы, запустите в этом каталоге `php setup.php`, и команда задаст их снова.

### 2. Подключите модуль

Composer найдёт пакет в каталоге `modules/` вашего сайта:

```sh
composer require acme/hours:@dev
```

Затем допишите модуль в список `MODULES` в файле `.env`. Имя модуля — это класс его бандла без слова `Bundle`:

```dotenv
MODULES=Hours
```

### 3. Запустите сайт в режиме разработки

```sh
APP_ENV=dev vendor/bin/adzercms-serve 127.0.0.1:8080
```

Откройте `http://127.0.0.1:8080/admin` и войдите. В разделе «Расширения» ваш модуль стоит в конце списка, его состояние — «Активен».

В режиме разработки вы меняете файл, обновляете страницу и сразу видите результат. Если в коде ошибка, страница покажет, в каком месте. Без `APP_ENV=dev` сайт работает из готовой сборки: новые страницы и тексты не появятся до [следующей сборки](maintenance.ru.md#изменить-сайт), а если вы изменили конструктор класса, страницы с этим классом сломаются. Поэтому не правьте модуль прямо на сайте, который открыт посетителям.

### 4. Добавьте настройку

Создайте файл `modules/hours/src/HoursSettings.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Translation\t;

final readonly class HoursSettings implements Owner
{
    private const LINES = 'hours.lines';

    public function __construct(private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::LINES, t('hours.setting.lines'), Type::Lines)];
    }

    /** @return list<string> */
    public function lines(): array
    {
        return $this->settings->lines(self::LINES);
    }
}
```

- `settingFields()` перечисляет поля модуля. Сайт найдёт этот класс по интерфейсу `Owner` и сам нарисует поля в админке
- `hours.lines` — имя настройки. Оно должно начинаться с имени модуля строчными буквами и точки, иначе вместо раздела настроек откроется ошибка
- `Type::Lines` — поле из нескольких строк. `Settings::lines()` возвращает эти строки списком
- `hours.setting.lines` — ключ перевода. Сам текст вы напишете на шаге 6

Регистрировать класс не нужно. Бандл из шаблона делает сервисом каждый класс из `src/`, кроме классов из `src/Entity/`.

### 5. Добавьте страницу

Создайте контроллер `modules/hours/src/Controller/HoursController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HoursController extends AbstractController
{
    public const PAGE = 'hours';

    #[Route('/hours', name: self::PAGE, defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    public function page(HoursSettings $settings): Response
    {
        return $this->render('@Hours/page.html.twig', ['hours' => $settings]);
    }
}
```

`Hosts::SITE` означает, что это страница публичного сайта. Если личный кабинет открывается на другом домене, страница откроется только на домене сайта.

Создайте шаблон `modules/hours/templates/page.html.twig`:

```twig
{% extends '@Design/layout.html.twig' %}

{% block title %}{{ 'hours.title'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_section.html.twig' with {heading: 'hours.title'|trans, level: 1} %}
    {% block content %}
        <ul>
            {% for line in hours.lines %}<li>{{ line }}</li>{% endfor %}
        </ul>
    {% endblock %}
{% endembed %}
{% endblock %}
```

Шапку, меню и подвал страницы рисует `@Design/layout.html.twig`, раздел с заголовком — `@Theme/_section.html.twig`. Когда владелец сайта выберет другую тему, ваша страница изменится вместе с остальным сайтом. `@Hours` — это каталог `templates/` вашего модуля.

### 6. Напишите тексты

Посетитель видит сайт на русском или на английском, поэтому в коде стоят только ключи, а сами тексты лежат в файлах перевода. Создайте файл `modules/hours/translations/messages+intl-icu.en.xlf`:

```xml
<?xml version="1.0" encoding="utf-8"?>
<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="en">
  <file id="messages.en">
    <unit id="hours.setting.lines">
      <segment>
        <source>hours.setting.lines</source>
        <target>Opening hours, each day on a new line</target>
      </segment>
    </unit>
    <unit id="hours.title">
      <segment>
        <source>hours.title</source>
        <target>Opening hours</target>
      </segment>
    </unit>
  </file>
</xliff>
```

Скопируйте его в `messages+intl-icu.ru.xlf`. В копии замените `trgLang="en"` на `trgLang="ru"`, `messages.en` на `messages.ru`, а тексты внутри `<target>` переведите: «Часы работы, каждый день с новой строки» и «Часы работы». Ключи в обоих файлах должны совпадать.

### 7. Добавьте ссылку в меню

Создайте файл `modules/hours/src/HoursLink.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteSections;

use function Symfony\Component\Translation\t;

final readonly class HoursLink implements SiteSections
{
    public function __construct(private HoursSettings $settings)
    {
    }

    public function sections(): array
    {
        return [] === $this->settings->lines() ? [] : [new MenuItem(HoursController::PAGE, t('hours.title'), 500)];
    }
}
```

`500` — вес ссылки: чем он меньше, тем раньше ссылка стоит в меню. Пока часы работы не заполнены, метод не возвращает ни одной ссылки, и посетитель не попадёт на пустую страницу.

Теперь проверьте модуль. Откройте в админке «Настройки» и в группе «Модули» выберите «Часы работы». Впишите две строки, `Пн–пт 10:00–20:00` и `Сб 11:00–18:00`, и сохраните. В меню сайта появится ссылка «Часы работы», а страница `http://127.0.0.1:8080/hours` покажет обе строки.

### 8. Укажите зависимости

Код использует пакеты, которых ещё нет в `composer.json` модуля. Их найдёт проверка сайта:

```sh
vendor/bin/adzercms-check
```

В выводе проверки такие пакеты называются shadow dependencies. Допишите их в `require` файла `modules/hours/composer.json`:

```json
"require": {
    "php": ">=8.4",
    "adzercms/contracts": "^1.0",
    "adzercms/core": "^1.0",
    "adzercms/theme-implementation": "^1.0",
    "symfony/dependency-injection": "7.4.*",
    "symfony/framework-bundle": "7.4.*",
    "symfony/http-foundation": "7.4.*",
    "symfony/routing": "7.4.*",
    "symfony/translation": "7.4.*"
}
```

`adzercms/theme-implementation` означает «любая тема». Шаблоны проверка не читает, поэтому об этой строке она не напомнит. Без неё тесты модуля запустятся без темы, и страница в них не откроется.

Передайте изменение в `composer.lock` сайта, иначе хук не пропустит коммит:

```sh
composer update acme/hours
```

### 9. Напишите тест

Создайте файл `modules/hours/tests/HoursPageTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class HoursPageTest extends SchemaTestCase
{
    public function testPageShowsHoursFromSettings(): void
    {
        [$field] = self::service(HoursSettings::class)->settingFields();
        self::service(Settings::class)->save($field, "Mon–Fri 10:00–20:00\nSat 11:00–18:00");

        $page = $this->client->request('GET', '/hours');

        self::assertResponseIsSuccessful();
        self::assertSame(['Mon–Fri 10:00–20:00', 'Sat 11:00–18:00'], $page->filter('main li')->extract(['_text']));
    }
}
```

Тесты запускаются на сайте, поэтому один раз для каждого модуля расскажите о них сайту:

1. В `composer.json` сайта добавьте в `autoload-dev` пространство имён тестов:

   ```json
   "autoload-dev": {
       "psr-4": {
           "Acme\\Hours\\Tests\\": "modules/hours/tests/",
           "AdzerCMS\\Core\\Tests\\": "vendor/adzercms/core/tests/"
       }
   }
   ```

2. В `phpunit.dist.xml` сайта перед `<extensions>` добавьте набор тестов. Имя набора — это имя модуля:

   ```xml
   <testsuites>
       <testsuite name="Hours">
           <directory>modules/hours/tests</directory>
       </testsuite>
   </testsuites>
   ```

3. Создайте для тестов пустую базу данных и запишите её адрес в [`.env.test.local`](maintenance.ru.md#проверять-обновления-тестами). Базу сайта здесь не указывайте: перед каждым запуском тесты удаляют все таблицы.
4. Запустите тесты:

   ```sh
   composer dump-autoload
   bin/phpunit --testsuite Hours
   ```

### 10. Опубликуйте модуль

Если модуль нужен только вашему сайту, закоммитьте `modules/hours` вместе с остальными изменениями сайта. Хук проверит модуль, запустит его тесты и соберёт сайт. На сервер модуль попадёт [так же, как любое другое изменение](maintenance.ru.md#изменить-сайт).

Если вы хотите поделиться модулем или продавать его, запустите [проверку модуля](#проверка-модуля), положите содержимое `modules/hours` в отдельный git-репозиторий и [разместите модуль в каталоге расширений](../packages/extensions/docs/publishing.ru.md).

## Другие задачи

- [Добавить страницу, вкладку или блок в админку и личный кабинет](module-development/admin-and-account.ru.md)
- [Вывести дату и сумму, принять файл, показать фотографии, подключить стили и карту](module-development/page-elements.ru.md)
- [Добавить настройки любого типа, хранить записи в базе данных, выполнять код по расписанию](module-development/data.ru.md)
- [Отправлять SMS через свою компанию, добавить капчу, счётчик посещений или другой конвертер в PDF](module-development/services.ru.md)
- [Пускать на сайт через другой сервис, открыть личный кабинет в мессенджере](module-development/sign-in.ru.md)
- [Открыть регистрацию, создавать пользователей из кода, ограничить администратора](module-development/users.ru.md)
- [Отправлять уведомления клиентам и администраторам, доставлять их своим способом, отвечать на сообщения боту](module-development/notifications.ru.md)
- [Публиковать присланное клиентами, например отзывы, только после проверки](module-development/moderation.ru.md)
- [Делать счета, билеты и другие документы PDF, печатать их и отправлять по почте](module-development/pdf.ru.md)
- Списывать деньги с баланса клиента: опишите операцию классом, который реализует `AdzerCMS\Balance\LedgerKind`, верните её из `AdzerCMS\Balance\LedgerKinds::kinds()` и вызовите `AdzerCMS\Balance\Ledger::record()` с суммой со знаком минус
- [Показывать новые данные на открытых страницах без перезагрузки](module-development/realtime.ru.md)
- [Показывать данные в мобильном приложении, отправлять push-уведомления на телефоны](module-development/mobile-app.ru.md)
- [Продавать товары и услуги модуля на площадке Опотопо](module-development/opotopo.ru.md)
- [Помочь поисковикам найти страницу, дать ей заголовок и описание](module-development/search-engines.ru.md)
- [Изменить вид сайта: шапку, шрифты, страницы других модулей, добавить свои блоки](module-development/site-design.ru.md)

## Что лежит в модуле

| Путь | Зачем нужен |
|---|---|
| `composer.json` | имя, описание и зависимости модуля |
| `src/<Имя>Bundle.php` | бандл, класс, который подключает модуль к сайту |
| `src/Controller/` | контроллеры. Маршруты сайт берёт из атрибутов `#[Route]` |
| `src/Entity/` | сущности Doctrine. Имена таблиц начинайте с имени модуля |
| `migrations/` | миграции, которые создают таблицы |
| `templates/` | шаблоны Twig, в коде — `@<Имя>` |
| `translations/` | тексты на английском и русском |
| `public/` | стили, скрипты и картинки. Адрес файла шаблон получает функцией `asset('bundles/<имя>/<файл>')`, имя модуля в нём пишется строчными буквами |
| `tests/` | тесты PHPUnit |

Подключать эти каталоги не нужно: когда модуль включён, сайт находит их сам.

Имена маршрутов, таблиц, настроек и ключей перевода общие для всех модулей сайта. Начинайте их с имени своего модуля, и они не совпадут с чужими.

## `composer.json` модуля

Шаблон заполняет этот файл вашими ответами. Вот что сайт берёт из него:

- `type` — всегда `adzercms-module`. По этому типу сайт отличает модули от других пакетов
- `extra.adzercms.bundle` — класс бандла. Два модуля с одинаковым именем бандла на один сайт не поставить: сборка остановится с ошибкой
- `extra.adzercms.title` — название модуля на английском и русском
- `description` и `extra.adzercms.description` — что делает модуль. В первом поле текст на английском, во втором — перевод
- `extra.adzercms.categories` — до трёх категорий, по которым модуль найдут в каталоге, например `["commerce", "marketing"]`. Все категории перечислены в [`AdzerCMS\Contracts\Module\Category`](../packages/contracts/src/Module/Category.php). Модуль без категории попадёт в «Прочее»

Если названия или описания нет на одном из языков, `vendor/bin/adzercms-check` сообщит об ошибке.

### Зависимости

В `require` перечислите каждый пакет и каждое расширение PHP, которые использует код модуля, даже если их уже установил другой пакет. Когда тот пакет перестанет ими пользоваться, Composer их удалит, и ваш модуль сломается.

- Если модуль работает только вместе с другим модулем, добавьте в `require` пакет того модуля. Когда администратор установит или обновит ваш модуль из админки, сайт включит оба. Если модули включают вручную, в `.env` должны быть оба имени, иначе сборка остановится
- Если нужен любой модуль какого-то вида, добавьте в `require` этот вид. Например, странице нужна тема, но всё равно какая: `"adzercms/theme-implementation": "^1.0"`. Другие виды называются так же: `adzercms/sms-implementation`, `adzercms/pdf-implementation`
- Если модуль умеет работать с другим пакетом, но может обойтись и без него, добавьте пакет в `suggest`
- Если модуль нужен только тестам, добавьте его в `require-dev` своего модуля. У установленного пакета Composer этот раздел не читает, поэтому запустите на сайте ещё и `composer require --dev <пакет>`

Проверка смотрит только на классы PHP. Если пакет нужен лишь шаблону или настройке бандла, проверка назовёт его лишним. Тогда создайте в корне модуля файл `composer-dependency-analyser.php`:

```php
<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())->ignoreErrorsOnPackages(['symfony/asset'], [ErrorType::UNUSED_DEPENDENCY]);
```

## Тесты

`bin/phpunit --testsuite Hours` включает ваш модуль, модули из его `require` и `require-dev` и по одному модулю каждого вида, который ему нужен. Остальные модули сайта выключены, поэтому вы заметите, если ваш модуль не работает без какого-то из них.

Если установлено несколько модулей одного вида, например две темы, тесты возьмут ту, которая включена в `.env`.

В ядре есть готовые классы для тестов, их пространство имён — `AdzerCMS\Core\Tests`:

- `SchemaTestCase` — основа для теста с базой данных. Класс создаёт таблицы и отменяет изменения каждого теста. `$this->client` открывает страницы, `self::service()` возвращает сервис, `$this->em` — менеджер сущностей Doctrine
- `HttpAnswers` отвечает вместо внешних сервисов: передайте ответы в метод `respond()`, и код модуля получит их, а запрос никуда не уйдёт

Если в модуле есть сущности, добавьте в набор тест ядра, который сравнивает их с миграциями. Он не пройдёт, если вы изменили сущность и забыли про миграцию:

```xml
<testsuite name="Hours">
    <directory>modules/hours/tests</directory>
    <file>vendor/adzercms/core/tests/Schema/MigrationsTest.php</file>
</testsuite>
```

Если тесту нужен сервис, которого на сайте нет, например замена платёжной системы, опишите его в файле `modules/hours/tests/services.php`. Сайт читает этот файл только в тестах.

## Проверка модуля

`vendor/bin/adzercms-check` быстро проверяет код всего сайта. Перед публикацией запустите ещё и полную проверку модуля. Базу данных она берёт из `.env.test.local` и, как и тесты, удаляет в ней все таблицы:

```sh
bin/php vendor/bin/adzercms-module-check acme/hours
```

Проверка идёт по списку ниже и останавливается на первой ошибке. Место ошибки названо в последней строке вывода: `module check failed: routes`.

- `build` — сайт с модулем собирается
- `catalogs` — у каждого ключа в коде есть текст, тексты есть на обоих языках, а в `composer.json` есть название и описание
- `routes` — модуль не называет маршруты админки и личного кабинета напрямую. Владелец сайта может заменить и админку, и кабинет, поэтому [делайте ссылки по-другому](module-development/admin-and-account.ru.md#ссылки-на-страницы-админки-и-личного-кабинета)
- `audit` — в пакетах, которые приходят на сайт вместе с вашим модулем, нет известных уязвимостей
- `phpstan` — PHPStan не находит ошибок в `src/`
- `psalm` — Psalm следит, чтобы данные из запроса не попали без проверки в SQL, в команду оболочки или в путь к файлу. В двух случаях нужен класс ядра. Простой текст возвращайте через `AdzerCMS\Core\Http\TextResponse`: тело обычного `Response` Psalm считает кодом HTML. Адрес сервера, который ввёл человек, пропускайте через `AdzerCMS\Core\Account\Hostname::host()`: метод вернёт доменное имя или IP-адрес, а для всего остального — `null`
- `boundary` — модуль не подменяет сервисы, маршруты, команды консоли и переводы других пакетов, а его миграции меняют только его таблицы
- `theme` — только для тем: в теме есть все шаблоны и стили, которыми пользуются страницы модулей

Чтобы проверить таблицы на нескольких серверах баз данных, перечислите их адреса через пробел в переменной окружения `TEST_DATABASES`.

### В CI

В шаблоне есть файл `.github/workflows/ci.yml`. Когда модуль лежит в своём репозитории на GitHub, проверка запускается на каждый push. Она ставит новый сайт со всеми модулями движка и вашим модулем и работает с PostgreSQL, MySQL и MariaDB. Если Composer не может поставить ваш модуль рядом с модулями движка, проверка заканчивается ошибкой `install`.

Когда вы опубликуете версию, AdzerCMS в течение суток проверит её ещё раз. Если ошибок нет, версия получит отметку «проверен» в списке расширений каждого сайта.

## Совместимость

Интерфейсы для модулей лежат в пакете `adzercms/contracts`. Несовместимые изменения в них выходят только в новой мажорной версии, поэтому строка `"adzercms/contracts": "^1.0"` защищает от них ваш модуль. Если вашим модулем пользуются другие модули, соблюдайте то же правило для своих интерфейсов.
