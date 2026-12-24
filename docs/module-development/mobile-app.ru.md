# Данные в мобильном приложении и push-уведомления

[English](mobile-app.md) | Русский

Это руководство для разработчиков модулей. Оно пригодится, если у сайта есть мобильное приложение или скоро появится. Приложение покажет часы работы с сайта. Когда администратор добавит сокращённый день, все, у кого установлено приложение, получат уведомление на телефон.

AdzerCMS не создаёт само приложение. Сайт передаёт приложению данные и отправляет уведомления, а экраны делают разработчики приложения.

Пример продолжает сокращённые дни из руководства [«Настройки, таблицы и задания по расписанию»](data.ru.md#храните-записи-в-своей-таблице).

## 1. Передайте данные приложению

Установите модуль, который отвечает приложению:

```sh
composer require adzercms/mobile
```

В файле `.env` добавьте `Mobile` в `MODULES`:

```dotenv
MODULES=Hours,Mobile
```

В файле `modules/hours/composer.json` добавьте строку в `require` и выполните `composer update acme/hours`:

```json
"adzercms/mobile": "^1.0",
```

У модуля есть таблица для телефонов, на которые пойдут уведомления. Создайте её в базе:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
```

Создайте файл `modules/hours/src/AppHours.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\ShortDay;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Mobile\Section;

final readonly class AppHours implements Section
{
    public function __construct(private HoursSettings $settings, private ShortDayRepository $days)
    {
    }

    public function data(): array
    {
        $lines = $this->settings->lines();
        if ([] === $lines) {
            return [];
        }

        return [
            'lines' => $lines,
            'short_days' => array_map(static fn (ShortDay $day): array => [
                'day' => $day->getDay()->format('Y-m-d'),
                'hours' => $day->getHours(),
            ], $this->days->upcoming()),
        ];
    }
}
```

Сайт сам находит этот класс по интерфейсу `Section` и вызывает `data()` при каждом запросе приложения. Такой класс в модуле один, поэтому возвращайте из него всё, что нужно приложению. Если показывать нечего, верните пустой массив. Здесь это случай, когда администратор ещё не заполнил часы работы.

Откройте `http://127.0.0.1:8080/api/mobile`. Этот адрес будет запрашивать приложение:

```json
{
  "sections": {
    "hours": {
      "lines": ["Mon–Fri 10:00–20:00", "Sat 11:00–18:00"],
      "short_days": [{"day": "2026-12-31", "hours": "10:00–15:00"}]
    }
  }
}
```

`hours` — имя вашего модуля строчными буквами. Если данные для приложения есть и у других модулей, их разделы стоят рядом. Вместо тире и русских букв браузер может показать коды вида `\u2013`. Так их записывает JSON, а приложение превращает коды обратно в буквы.

Прежде чем сообщить адрес разработчикам приложения, проверьте три вещи:

- В ответе нет ничего личного. Приложение запрашивает его без входа, поэтому этот адрес любой может открыть в браузере
- Имена вас устраивают. Люди обновляют приложения, когда захотят, и через год на части телефонов ещё будет стоять сегодняшняя версия. Если переименовать `short_days`, на этих телефонах сокращённые дни пропадут. Новые имена добавлять можно, а прежние не меняйте и не убирайте
- Тексты из файлов перевода — это строки. Получайте их методом `trans()` интерфейса `TranslatorInterface`: `t()` возвращает объект, и приложение получило бы `{}`. Язык сайт выбирает по заголовку `Accept-Language`, поэтому приложение должно передавать в нём язык телефона

## 2. Подключите сервис уведомлений

Сайт не отправляет уведомления на телефоны напрямую. Он передаёт их сервису Expo, тот — Google и Apple, а они показывают уведомление на телефоне. Expo бесплатен и работает с приложениями на React Native, в которых есть библиотека `expo-notifications`. Если ваше приложение получает уведомления иначе, [подключите его сервис](#подключите-другой-сервис-уведомлений).

Установите модуль:

```sh
composer require adzercms/expo
```

Выберите его в файле `.env`:

```dotenv
PUSH_MODULE=Expo
```

Откройте в админке «Настройки» и в группе «Доставка push» выберите «Expo». Шаги над полем объясняют, где взять токен доступа. Введите его и сохраните.

## 3. Подпишите приложение на уведомления

Expo выдаёт каждому телефону токен, строку вида `ExponentPushToken[…]`. Чтобы отправить уведомление на телефон, сайт должен знать его токен. Как приложению спросить у человека разрешение и получить токен, показано в [руководстве Expo](https://docs.expo.dev/push-notifications/push-notifications-setup/). После этого приложение передаёт токен сайту:

```js
await fetch('https://company.example/api/mobile/token', {
  method: 'POST',
  headers: {'Content-Type': 'application/json'},
  body: JSON.stringify({token}),
});
```

Приложению нужно делать это при каждом запуске. Токен может смениться, а если Expo больше не может доставить уведомление на телефон, сайт удаляет токен этого телефона. Токен, который у сайта уже есть, второй раз не сохраняется.

Сайт отвечает кодом:

- 204 — сайт сохранил токен
- 422 — строка не похожа на токен Expo, или на сайте ещё не настроен сервис уведомлений
- 429 — с одного IP-адреса пришло больше пяти токенов за десять минут. Так бывает, когда много людей пользуются одной сетью Wi-Fi. Делать ничего не нужно: приложение передаст токен при следующем запуске

Телефон не может открыть сайт на вашем компьютере, поэтому для проверки передайте токен сами. Приложение из примера в руководстве Expo показывает свой токен на экране, скопируйте его в команду:

```sh
curl -i -H 'Content-Type: application/json' -d '{"token": "ExponentPushToken[…]"}' http://127.0.0.1:8080/api/mobile/token
```

## 4. Отправьте уведомление

Измените `modules/hours/src/ShortDays.php`. Конструктору понадобятся ещё три сервиса:

```php
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Mobile\Push;
use Symfony\Contracts\Translation\TranslatorInterface;
```

```php
public function __construct(
    private ShortDayRepository $days,
    private EntityManagerInterface $em,
    private TranslatorInterface $translator,
    private Language $language,
    private Push $push,
) {
}
```

В конце метода `save()`, после `flush()`, сообщите о дне, если он новый:

```php
if (null === $record) {
    $this->announce($date, $hours);
}

return null;
```

Добавьте метод, который отправляет уведомление:

```php
private function announce(\DateTimeImmutable $day, string $hours): void
{
    $language = $this->language->instance();

    $this->push->send(
        $this->translator->trans('hours.title', locale: $language),
        $this->translator->trans('hours.short_day.notice', ['day' => $day, 'hours' => $hours], locale: $language),
        ['screen' => 'hours'],
    );
}
```

- Первые два аргумента — заголовок и текст. На все телефоны приходит один и тот же текст, поэтому берите язык сайта из `Language::instance()`. Иначе текст был бы на языке администратора, который добавил день
- Третий аргумент — данные для приложения, человек их не видит. Значения — строки, числа или `true` и `false`. По `screen` приложение понимает, что открыть, когда человек нажмёт на уведомление. [Как приложение получает эти данные](https://docs.expo.dev/push-notifications/receiving-notifications/), показано в руководстве Expo
- `send()` не заставляет администратора ждать: уведомления уходят после того, как страница отправлена в браузер, или по окончании консольной команды

Уведомление приходит на все телефоны с приложением. Отправить его одному клиенту нельзя: сайт не знает, чьему телефону принадлежит токен. Чтобы написать одному клиенту, используйте [почту и ботов](notifications.ru.md).

Теперь добавьте день в разделе админки «Сокращённые дни». На телефоне появится уведомление «Часы работы» с текстом «31 декабря: 10:00–15:00».

Если уведомления нет, посмотрите в `var/log/dev.log`:

- `Push delivery failed: Expo refused send with 401 AUTHENTICATION_ERROR`. В настройках указан неверный токен доступа
- После добавления дня нет запроса к `exp.host`. У сайта нет ни одного токена. Передайте токен ещё раз и проверьте, что пришёл ответ 204
- Запрос есть, ответ на него — 200. Expo принял уведомление, но Google или Apple могли его отклонить. Ответ об этом у Expo появляется через 15 минут. На сервере сайт спрашивает о нём сам. На своём компьютере подождите 15 минут, выполните `APP_ENV=dev bin/console adzercms:mobile` и найдите в журнале `Push notifications refused` с причиной. `InvalidCredentials` означает, что вы не передали Expo ключи Google или Apple для своего приложения. Остальные причины перечислены в [документации Expo](https://docs.expo.dev/push-notifications/sending-notifications/#push-receipt-errors)

На сервере ошибки записаны в `var/log/prod-<дата>.log`.

## 5. Напишите тест

Для теста не нужны ни телефон, ни Expo: в модуле `mobile` есть замена для тестов, `Courier`, которая запоминает уведомления. Сообщите сайту, где она лежит: добавьте строку в `autoload-dev` в `composer.json` сайта и выполните `composer dump-autoload`:

```json
"AdzerCMS\\Mobile\\Tests\\": "vendor/adzercms/mobile/tests/"
```

Создайте файл `modules/hours/tests/AppHoursTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\Tests\Fixture\Courier;

final class AppHoursTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-24');
        [$lines] = self::service(HoursSettings::class)->settingFields();
        self::service(Settings::class)->save($lines, 'Mon–Fri 10:00–20:00');
    }

    public function testAppGetsHoursAndNewShortDay(): void
    {
        $this->client->jsonRequest('POST', '/api/mobile/token', ['token' => 'courier:phone']);
        $this->admin();
        $this->post('/admin/hours/short-days/new', ['day' => '2026-12-31', 'hours' => '10:00–15:00']);

        self::assertEquals([
            [['courier:phone'], new Message('Opening hours', 'December 31: 10:00–15:00', ['screen' => 'hours'])],
        ], self::service(Courier::class)->sent);

        $this->client->request('GET', '/api/mobile');

        self::assertJsonStringEqualsJsonString(
            '{"sections": {"hours": {"lines": ["Mon–Fri 10:00–20:00"], "short_days": [{"day": "2026-12-31", "hours": "10:00–15:00"}]}}}',
            (string) $this->client->getResponse()->getContent(),
        );
    }
}
```

`Courier` принимает любой токен, который начинается с `courier:`. Каждый элемент `sent` — это список токенов и сообщение, которое на них ушло.

## Если модуль может работать без приложения

Часы работы полезны и на сайте без приложения. Если вы не хотите, чтобы каждый сайт с вашим модулем включал `Mobile`, перенесите `adzercms/mobile` из `require` в `require-dev` для тестов и добавьте его в `suggest`:

```json
"require-dev": {
    "adzercms/mobile": "^1.0"
},
"suggest": {
    "adzercms/mobile": "the mobile app of the site shows the opening hours and announces short days"
},
```

На сайте без этого пакета нет интерфейса `Section`, и загрузить `AppHours` сайт не может. В файле `modules/hours/src/HoursBundle.php` добавьте `'../src/AppHours.php'` в список `exclude()` и создавайте сервис из этого класса, только когда интерфейс есть:

```php
use AdzerCMS\Mobile\Section;
```

```php
if (interface_exists(Section::class)) {
    $container->services()->set(AppHours::class)->autowire()->autoconfigure();
}
```

В файле `modules/hours/src/ShortDays.php` сделайте `Push` необязательным. Если на сайте нет `Mobile`, конструктор получит `null`, и день сохранится без уведомления:

```php
private ?Push $push = null,
```

```php
$this->push?->send(
```

## Подключите другой сервис уведомлений

Допустим, ваше приложение написано без Expo и получает уведомления прямо от Google. Приложение передаёт сайту токен, который выдал Google, а модуль `expo` отвечает на такой токен кодом 422.

Создайте для сервиса модуль так же, как [модуль для SMS](services.ru.md#1-создайте-модуль). Его `kind()` возвращает `PushKind::Delivery`, в `provide` указан `adzercms/push-implementation`, в `require` — `adzercms/mobile`. Имя модуля запишите в `PUSH_MODULE` вместо `Expo`. Модулю нужен один класс, за образец возьмите [`packages/expo/src/ExpoPush.php`](../../packages/expo/src/ExpoPush.php). Он реализует интерфейс [`PushDelivery`](../../packages/mobile/src/PushDelivery.php):

- `settingFields()` возвращает поля для ключей сервиса. Администратор увидит их в настройках
- `ready()` возвращает `false`, пока ключи не введены. До этого сайт не сохраняет токены и не отправляет уведомления
- `accepts()` получает строку от приложения и говорит, похожа ли она на токен вашего сервиса. Отправить строку на этот адрес может кто угодно, а сохраняет сайт только те, которые вы признали
- `portion()` возвращает число телефонов, которое сервис принимает одним запросом. Если это 100, а токенов на сайте 250, сайт вызовет `send()` три раза
- `send()` получает список токенов и `Message` с заголовком, текстом и данными. Метод возвращает `Tickets`
- `receipts()` не раньше чем через 15 минут получает квитанции, которые вернул `send()`, и возвращает `Receipts`. Если квитанций у сервиса нет, верните пустой `new Receipts()`

Квитанция — это номер, по которому у сервиса можно позже спросить, дошло ли уведомление до Google или Apple. В `Tickets` три поля:

- `receipts` — квитанции уведомлений, которые сервис принял, ключ — токен
- `gone` — токены телефонов, на которые сервис больше не может доставить уведомление, например потому, что приложение удалили. Сайт удалит эти токены у себя
- `refusals` — причины, по которым сервис не принял уведомление, ключ — токен. Сайт записывает их в журнал

В `Receipts` тоже есть `gone` и `refusals`, только с квитанциями вместо токенов, и ещё `delivered` — список квитанций тех уведомлений, которые переданы дальше. Если сервис ответа ещё не знает, не указывайте квитанцию: сайт спросит о ней снова, но не дольше суток.

Если сервис не отвечает или отклоняет весь запрос, бросьте `PushFailed` с причиной. Сайт запишет её в журнал и перейдёт к следующим токенам. Задайте запросу короткое время ожидания: администратор ответа не ждёт, но процесс PHP занят, пока запрос не закончится.
