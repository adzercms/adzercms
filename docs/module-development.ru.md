# Свой модуль

[English](module-development.md) | Русский

Инструкция по созданию модуля — своей функции для сайта на AdzerCMS. Нужны знание PHP и Symfony и [сайт на своём компьютере](installation.ru.md#сайт-на-своём-компьютере).

Пример — модуль с часами работы компании: администратор вписывает их в настройках, посетители видят на странице сайта. Команды запускайте в каталоге сайта.

## Создать модуль

1. Создайте модуль из шаблона:

   ```sh
   composer create-project adzercms/module-skeleton modules/hours --stability=dev --no-install
   ```

   Ответьте на вопросы:

   - `Package name`: `acme/hours`, ваша компания и имя модуля
   - `Namespace`: нажмите Enter
   - `Bundle class`: нажмите Enter
   - `Module title, in English`: `Opening hours`
   - `Module title, in Russian`: `Часы работы`
   - `What the module does, in English`: `Shows the opening hours on a page of the site`
   - `What the module does, in Russian`: `Показывает часы работы на странице сайта`

   Если ошиблись, удалите `modules/hours` и создайте модуль ещё раз.

2. Установите модуль и включите его:

   ```sh
   composer require acme/hours:@dev
   echo 'MODULES=Hours' >> .env
   ```

   `Hours` — класс бандла без слова `Bundle`. Если в `.env` уже есть список `MODULES`, допишите имя в него через запятую.

3. Запустите сайт в режиме разработки:

   ```sh
   APP_ENV=dev vendor/bin/adzercms-serve 127.0.0.1:8080
   ```

4. Откройте `http://127.0.0.1:8080/admin`, войдите и перейдите в «Расширения». Ваш модуль — в конце списка, его состояние — «Активен».

В режиме разработки правка кода видна сразу после обновления страницы, а ошибка показана с местом в коде. Без `APP_ENV=dev` сайт работает из сборки и получает правки только при [следующей](maintenance.ru.md#изменить-сайт), поэтому на сервере с посетителями модуль не правьте.

## Написать тексты

Сайт говорит на русском и английском, поэтому в коде стоят только ключи текстов, а сами тексты лежат в файлах перевода.

1. Создайте `modules/hours/translations/messages+intl-icu.en.xlf`:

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

2. Создайте `modules/hours/translations/messages+intl-icu.ru.xlf` с теми же ключами:

   ```xml
   <?xml version="1.0" encoding="utf-8"?>
   <xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="ru">
     <file id="messages.ru">
       <unit id="hours.setting.lines">
         <segment>
           <source>hours.setting.lines</source>
           <target>Часы работы, каждый день с новой строки</target>
         </segment>
       </unit>
       <unit id="hours.title">
         <segment>
           <source>hours.title</source>
           <target>Часы работы</target>
         </segment>
       </unit>
     </file>
   </xliff>
   ```

Начинайте ключи с имени модуля: они общие для всех модулей сайта.

## Добавить настройку

1. Создайте `modules/hours/src/HoursSettings.php`:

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

   Имя настройки `hours.lines` начинается с имени модуля строчными буквами и точки, иначе вместо настроек откроется ошибка.

2. Откройте в админке «Настройки». В группе «Модули» появился пункт «Часы работы».
3. Впишите `Пн–пт 10:00–20:00` и `Сб 11:00–18:00`, каждый день с новой строки, и сохраните.

Регистрировать классы из `src/` не нужно. Этот класс сайт находит по интерфейсу `Owner` и сам рисует поле. Поля для числа, пароля, выбора из списка и другие описаны на странице [«Настройки, таблицы и задания по расписанию»](module-development/data.ru.md).

## Добавить страницу

1. Создайте контроллер `modules/hours/src/Controller/HoursController.php`:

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

   `Hosts::SITE` отмечает страницу публичного сайта: если личный кабинет на другом домене, там она не откроется.

2. Создайте шаблон `modules/hours/templates/page.html.twig`:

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

   Шапку, меню и подвал рисует `@Design/layout.html.twig`, раздел с заголовком — `@Theme/_section.html.twig`. С другой темой ваша страница изменится вместе со всем сайтом.

3. Откройте `http://127.0.0.1:8080/hours`. На странице — обе строки из настроек.

## Добавить ссылку в меню

1. Создайте `modules/hours/src/HoursLink.php`:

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

   `500` — вес: ссылки с меньшим весом стоят раньше. Пока часы работы не заполнены, ссылки нет.

2. Обновите страницу сайта. В меню появилась ссылка «Часы работы».

## Указать зависимости

1. Проверьте код. Пакеты, которые модуль использует, но не назвал в своём `composer.json`, проверка перечислит как shadow dependencies:

   ```sh
   vendor/bin/adzercms-check
   ```

2. Добавьте их в `composer.json` модуля и в `composer.lock` сайта:

   ```sh
   composer require --working-dir=modules/hours --no-update 'adzercms/core:^1.0' 'adzercms/theme-implementation:^1.0' 'symfony/framework-bundle:7.4.*' 'symfony/http-foundation:7.4.*' 'symfony/routing:7.4.*' 'symfony/translation:7.4.*'
   composer update acme/hours
   ```

   `adzercms/theme-implementation` означает любую тему. Шаблоны проверка не читает и об этой строке не скажет.

3. Проверьте код ещё раз. Теперь ошибок нет.

## Написать тест

1. Создайте `modules/hours/tests/HoursPageTest.php`:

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

2. Добавьте пространство имён тестов в `autoload-dev` файла `composer.json` сайта:

   ```json
   "autoload-dev": {
       "psr-4": {
           "Acme\\Hours\\Tests\\": "modules/hours/tests/",
           "AdzerCMS\\Core\\Tests\\": "vendor/adzercms/core/tests/"
       }
   }
   ```

3. Добавьте набор тестов в `phpunit.dist.xml` сайта перед `<extensions>`. Имя набора — это имя модуля:

   ```xml
   <testsuites>
       <testsuite name="Hours">
           <directory>modules/hours/tests</directory>
       </testsuite>
   </testsuites>
   ```

4. Создайте базу данных для тестов. Базу сайта им не давайте: перед каждым запуском тесты удаляют все таблицы:

   ```sh
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und my-site-test
   echo "DATABASE_URL=\"postgresql://$USER@localhost/my-site-test?host=/run/postgresql&charset=utf8\"" > .env.test.local
   ```

5. Запустите тесты:

   ```sh
   composer dump-autoload
   bin/phpunit --testsuite Hours
   ```

   Последняя строка — `OK`.

## Опубликовать модуль

Модуль только для своего сайта коммитят вместе с сайтом. Хук проверит его, запустит тесты и соберёт сайт:

```sh
git add -A
git commit -m 'Opening hours'
```

На сервер модуль попадёт [как любое другое изменение](maintenance.ru.md#изменить-сайт).

Чтобы поделиться модулем или продавать его, положите содержимое `modules/hours` в отдельный git-репозиторий, запустите [проверку модуля](#проверка-модуля) и [разместите модуль в каталоге расширений](../packages/extensions/docs/publishing.ru.md).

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

Эти каталоги сайт находит сам:

| Путь | Зачем нужен |
|---|---|
| `composer.json` | имя, описание и зависимости |
| `src/<Имя>Bundle.php` | бандл, класс, который подключает модуль к сайту |
| `src/Controller/` | контроллеры, маршруты сайт берёт из атрибутов `#[Route]` |
| `src/Entity/` | сущности Doctrine |
| `migrations/` | миграции, которые создают таблицы |
| `templates/` | шаблоны Twig, в коде — `@<Имя>` |
| `translations/` | тексты на английском и русском |
| `public/` | стили, скрипты и картинки. Их адрес в шаблоне — `asset('bundles/<имя>/<файл>')`, имя модуля в нём пишется строчными буквами |
| `docs/` | инструкция для владельца сайта: `guide.md` на английском, `guide.ru.md` на русском, снимки экрана — в `images/`. Админка открывает её ссылкой «Инструкция» в строке модуля и на странице его настроек |
| `tests/` | тесты PHPUnit |

Имена маршрутов, таблиц, настроек и ключей перевода начинайте с имени модуля, иначе они могут совпасть с именами другого модуля.

## `composer.json` модуля

Шаблон заполняет эти поля вашими ответами:

- `type` — всегда `adzercms-module`, по нему сайт отличает модули от других пакетов
- `description` и `extra.adzercms.description` — что делает модуль, на английском и на русском
- `extra.adzercms.title` — название модуля на обоих языках
- `extra.adzercms.bundle` — класс бандла. Два модуля с одинаковым именем класса на одном сайте не работают, даже если у них разные пространства имён

Перед публикацией добавьте сами до трёх категорий для каталога: `"categories": ["commerce", "marketing"]` в `extra.adzercms`. Все они перечислены в [`AdzerCMS\Contracts\Module\Category`](../packages/contracts/src/Module/Category.php). Модуль без категории попадёт в «Прочее».

Если работу модуля описывает инструкция другого вашего модуля, назовите его пакет в `extra.adzercms.guide`, например `"guide": "acme/shop"`. Ссылка «Инструкция» откроет её, когда тот модуль включён.

### Зависимости

В `require` перечислите каждый пакет и каждое расширение PHP, которые использует код, даже если их уже установил другой пакет. Иначе модуль сломается, когда тот пакет перестанет ими пользоваться.

- Если модулю нужен другой модуль, добавьте в `require` его пакет. Установка из админки включит оба. В `.env` оба имени вписывают вручную, иначе сборка остановится
- Если подойдёт любой модуль какого-то вида, добавьте в `require` вид: `"adzercms/theme-implementation": "^1.0"`, `"adzercms/sms-implementation": "^1.0"`, `"adzercms/pdf-implementation": "^1.0"`
- Если модуль обойдётся и без пакета, добавьте пакет в `suggest`
- Если модуль нужен только тестам, добавьте его пакет в `require-dev` своего модуля и запустите на сайте `composer require --dev <пакет>`: у установленного пакета Composer этот раздел не читает

`"adzercms/contracts": "^1.0"` защищает модуль от несовместимых изменений в интерфейсах движка: они выходят только в новой мажорной версии. Если интерфейсами вашего модуля пользуются другие модули, выпускайте несовместимые изменения так же.

Если пакет нужен только шаблону или настройке бандла, проверка назовёт его лишним. Создайте в корне модуля `composer-dependency-analyser.php`:

```php
<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())->ignoreErrorsOnPackages(['symfony/asset'], [ErrorType::UNUSED_DEPENDENCY]);
```

## Тесты

`bin/phpunit --testsuite Hours` включает только ваш модуль, модули из его `require` и `require-dev` и по одному модулю каждого нужного ему вида. Если модулей одного вида несколько, например две темы, тесты берут тот, который указан в `.env`.

Классы для входа на сайт, отправки форм, ответов чужих сервисов и другие перечислены в разделе [«Написать тест»](engine-development.ru.md#написать-тест) инструкции по движку.

Если в модуле есть сущности, добавьте в набор тест ядра. Он не пройдёт, если вы изменили сущность и забыли про миграцию:

```xml
<testsuite name="Hours">
    <directory>modules/hours/tests</directory>
    <file>vendor/adzercms/core/tests/Schema/MigrationsTest.php</file>
</testsuite>
```

Если тесту нужен сервис, которого на сайте нет, например замена платёжной системы, опишите его в `modules/hours/tests/services.php`. Сайт читает этот файл только в тестах.

## Проверка модуля

Перед публикацией проверьте модуль полностью. Проверка, как и тесты, удаляет все таблицы в базе из `.env.test.local`:

```sh
bin/php vendor/bin/adzercms-module-check acme/hours
```

Если всё хорошо, последняя строка — `module check passed`. Иначе в ней назван шаг с ошибкой, например `module check failed: routes`:

- `build` — сайт с модулем не собирается
- `catalogs` — у ключа нет текста или текст есть не на обоих языках, или в `composer.json` нет названия или описания
- `routes` — модуль называет маршруты админки или личного кабинета. Владелец сайта может заменить и то и другое, [делайте такие ссылки по-другому](module-development/admin-and-account.ru.md#ссылки-на-страницы-админки-и-личного-кабинета)
- `audit` — в пакете, который приходит вместе с модулем, есть известная уязвимость
- `phpstan` — PHPStan нашёл ошибку в `src/`
- `psalm` — данные из запроса попадают в SQL, команду оболочки, путь к файлу или HTML без проверки. Простой текст возвращайте через `AdzerCMS\Core\Http\TextResponse`: обычный `Response` Psalm считает кодом HTML. Адрес сервера, который ввёл человек, пропускайте через `AdzerCMS\Core\Account\Hostname::host()`: метод вернёт `null`, если это не доменное имя и не IP-адрес
- `boundary` — модуль подменяет сервис, маршрут, команду консоли или перевод другого пакета, или его миграция меняет чужую таблицу
- `theme` — в теме нет шаблона или стиля, которым пользуются страницы модулей

Чтобы проверить миграции на нескольких серверах, перечислите адреса их баз через пробел в переменной окружения `TEST_DATABASES`.

Если модуль лежит в своём репозитории на GitHub, та же проверка запускается на каждый push и работает с PostgreSQL, MySQL и MariaDB: в шаблоне есть `.github/workflows/ci.yml`. У неё есть ещё одна ошибка, `install`: Composer не может поставить модуль рядом с модулями движка.

Опубликованную версию AdzerCMS в течение суток проверит ещё раз. Если ошибок нет, версия получит отметку «проверен» в списке расширений каждого сайта.
