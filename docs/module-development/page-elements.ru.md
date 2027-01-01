# Даты, суммы, файлы и стили на страницах модуля

[English](page-elements.md) | Русский

Инструкция по датам, суммам, файлам, состояниям, стилям и карте на странице модуля. Нужны знание PHP и Symfony и модуль `Hours` из инструкции [«Страницы в админке и личном кабинете»](admin-and-account.ru.md).

С этими приёмами страница говорит на языке читателя и выглядит как остальной сайт, даже когда владелец выберет другую тему, а клиент включит тёмную.

Тексты для новых ключей добавляйте в оба файла перевода, как [в первом модуле](../module-development.ru.md#написать-тексты), а в конце запустите `vendor/bin/adzercms-check`: проверка назовёт пакеты, которые нужно дописать в `require` модуля.

## Даты

Читатель сайта на русском видит 24.12.2026, на английском — 12/24/2026. Фильтр `date` в Twig о языке не знает, поэтому выводите даты готовыми ключами:

```twig
{{ 'core.moment.day'|trans({at: hours.dayOff}) }}
```

| Ключ | На русском | На английском |
|---|---|---|
| `core.moment.day` | 24.12.2026 | 12/24/2026 |
| `core.moment.time` | 13:33 | 1:33 PM |
| `core.moment.day_time` | 24.12.2026, 13:33 | 12/24/2026, 1:33 PM |
| `core.moment.day_month` | 24.12 | 12/24 |
| `core.moment.month` | декабрь | December |

Если дата стоит внутри фразы, опишите её прямо в тексте фразы, например `{day, date, ::MMMMd} не работаем`, и передайте саму дату: `{{ 'hours.day_off.notice'|trans({day: hours.dayOff}) }}`. Буквы после `::` перечисляют части даты: `y` — год, `MM` — месяц числом, `MMMM` — месяц словом, `d` — день. Порядок частей и знаки между ними зависят от языка.

## Суммы

Фильтр `money` добавляет знак рубля и округляет до целых рублей, `precise` показывает копейки, если они есть, и принимает код другой валюты:

```twig
{{ '1500.50'|money }}    {# 1 501 ₽, на английском ₽1,501 #}
{{ '1500.50'|precise }}  {# 1 500,50 ₽, на английском ₽1,500.50 #}
{{ '1500.00'|precise }}  {# 1 500 ₽, на английском ₽1,500 #}
{{ '20.00'|precise('USD') }}  {# 20 $, на английском $20 #}
```

Напишем посетителям, сколько стоит выезд в выходной. Текст ключа `hours.call` — `Выезд к вам в выходной стоит {price}`:

```twig
<p class="hours-call">{{ 'hours.call'|trans({price: 1500|money}) }}</p>
```

В коде PHP используйте `AdzerCMS\Core\Ui\Money`: `t('hours.call', ['price' => Money::rubles('1500')])`. `Money::precise()` делает то же самое с копейками. Храните суммы строками и считайте их методами этого же класса, `Money::add()` и `Money::multiply()`: `float` при округлении теряет копейки.

## Состояния

Состояние проще заметить, когда оно выделено цветом. Добавьте в `HoursSettings` метод и импортируйте `AdzerCMS\Contracts\Ui\Badge`:

```php
public function state(): Badge
{
    return null === $this->dayOff() ? Badge::good(t('hours.state.open')) : Badge::warn(t('hours.state.day_off'));
}
```

Метку рисует функция `badge()`. Поставьте её рядом с заголовком страницы в файле `modules/hours/templates/admin/hours.html.twig`:

```twig
{% block heading %}{{ 'hours.title'|trans }} {{ badge(hours.state) }}{% endblock %}
```

- `Badge::good()` — зелёная: всё хорошо
- `Badge::warn()` — оранжевая: нужно обратить внимание
- `Badge::bad()` — красная: ошибка
- `Badge::idle()` — серая: выключено или неважно

Если состояния — это варианты перечисления `enum`, реализуйте в нём интерфейс `AdzerCMS\Contracts\Ui\Badged` и передавайте вариант прямо в `badge()`.

## Кнопки и окна

Для обычных действий берите готовые тексты сайта, тогда одинаковые кнопки везде называются одинаково: `core.action.save`, `core.action.edit`, `core.action.drop` для «Удалить», `core.action.create`, `core.action.close`, `core.action.copy`, а для ссылки из записи обратно к списку — `core.action.to_list`. Если действие особенное, например «Объявить выходной», напишите свой текст.

- `<button>` — главная кнопка. Для менее важной кнопки добавьте класс `secondary`, для действия, которое нельзя отменить, — класс `danger`
- `<a class="button">` — ссылка, которая выглядит как кнопка
- На странице публичного сайта добавляйте класс `button` и к тегу `<button>`: `<button class="button">`. [Дизайн сайта](site-design.ru.md) оформляет именно этот класс, и кнопка без него может остаться без оформления
- `data-confirm="вопрос"` у формы или кнопки — перед отправкой формы сайт задаст этот вопрос
- `data-record="адрес"` открывает адрес в окне. Как сделать окно, описано в разделе [«Нарисуйте страницу и окно»](admin-and-account.ru.md#4-нарисуйте-страницу-и-окно)

Если действие не выполнено, подскажите человеку, что делать. `AdzerCMS\Contracts\Refusal` принимает причину, а если её можно исправить на другой странице — ещё маршрут и параметры этой страницы. Тогда макрос `reason()` из `@Theme/_refusal.html.twig` покажет причину ссылкой:

```php
return new Refusal(t('hours.refusal.empty'), DayOffController::PAGE);
```

## Файлы

Чтобы администратор приложил объявление о праздниках в PDF, а посетители скачали его с сайта, добавьте форму в блок `page` файла `modules/hours/templates/admin/hours.html.twig`:

```twig
<form method="post" action="{{ path('hours_admin_notice') }}" enctype="multipart/form-data">
    {{ csrf_field() }}
    <div class="fields">
        <label>{{ 'hours.notice.file'|trans }}
            {% include '@Theme/_file.html.twig' with {name: 'notice', accept: '.pdf', required: true} only %}
        </label>
    </div>
    <button type="submit">{{ 'core.action.save'|trans }}</button>
</form>
```

Примите файл в контроллере `modules/hours/src/Controller/NoticeController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\Controller\Admin\DayOffController;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Attachment\Allowance;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

final class NoticeController extends AbstractController
{
    private const FILE = 'notice.pdf';

    public function __construct(#[Autowire('%adzercms.files_dir%/hours')] private readonly string $directory)
    {
    }

    #[Route('/admin/hours/notice', name: 'hours_admin_notice', methods: ['POST'])]
    #[IsGranted(Role::ADMIN)]
    public function save(Request $request): Response
    {
        $file = $request->files->get('notice');
        if (!$file instanceof UploadedFile) {
            throw new BadRequestHttpException();
        }

        $refusal = (new Allowance(5, ['pdf']))->refusal($file);
        if (null === $refusal) {
            $file->move($this->directory, self::FILE);
            $this->addFlash('success', t('hours.notice.saved'));
        } else {
            $this->addFlash('error', $refusal->reason);
        }

        return $this->redirectToRoute(DayOffController::PAGE);
    }

    #[Route('/hours/notice.pdf', name: 'hours_notice', defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    public function show(): Response
    {
        $path = $this->directory.'/'.self::FILE;

        return is_file($path) ? $this->file($path) : throw $this->createNotFoundException();
    }
}
```

- `@Theme/_file.html.twig` рисует кнопку на языке страницы, а рядом с ней — имена выбранных файлов. Шаблону нужны `name` и `accept`, ещё можно передать `id`, `multiple` для нескольких файлов и `required`
- Файл уходит на сервер сразу, как только человек его выбрал, а поле показывает ход загрузки. Делать для этого ничего не нужно: контроллер, как обычно, получит файл из `$request->files`. Если человек отправит форму раньше, чем файл загрузится, форма уйдёт на сервер сразу после файла
- `accept` только помогает выбрать файл, браузер ничего не проверяет. `Allowance` на сервере проверяет размер в мегабайтах и расширение и возвращает готовую причину, например «Файлы txt не принимаются»
- Сохраняйте файлы только в каталог из параметра `adzercms.files_dir`. Остальные каталоги сайта заменяет обновление, и на сервере сайт не может в них писать
- По адресу посетитель этот каталог не откроет. Поэтому файл отдаёт контроллер, и в нём вы решаете, кому можно его скачать

Чтобы изменить файл до отправки, например уменьшить фото, обработайте в своём скрипте событие `file:prepare`. Запишите в `event.detail.task` функцию, которая получает список файлов и `AbortSignal` и возвращает промис с новым списком. Если промис завершится ошибкой, поле покажет её текст.

## Свои стили

Положите стили в файл `modules/hours/public/hours.css`, а цвета берите из переменных темы:

```css
.hours-call {
    padding: 12px 16px;
    border: 1px solid var(--border);
    border-radius: var(--radius, 10px);
    background: color-mix(in oklab, var(--primary) 8%, var(--surface));
    color: var(--text);
}

.hours-map {
    width: 100%;
    height: 320px;
    border: 0;
}
```

Подключите файл в шаблоне страницы `modules/hours/templates/page.html.twig`:

```twig
{% block styles %}{{ parent() }}<link rel="stylesheet" href="{{ asset('bundles/hours/hours.css') }}">{% endblock %}
```

Функции `asset()` нужен пакет `symfony/asset`. Допишите `"symfony/asset": "7.4.*"` в `require` модуля и назовите этот пакет в файле [`composer-dependency-analyser.php`](../module-development.ru.md#зависимости), потому что шаблоны проверка не читает.

Эти переменные есть в любой теме:

- `--bg` — фон страницы, `--surface` — фон карточек и окон
- `--text` — текст, `--text-muted` — подсказки и подписи, `--border` — рамки
- `--primary` — основной цвет сайта для кнопок и рамок, `--on-primary` — текст на этом цвете, `--primary-text` — ссылки и выделенный текст на обычном фоне
- `--success`, `--warning`, `--error` — цвета состояний

В каждой переменной уже есть два цвета, для светлой и для тёмной темы, поэтому отдельные стили для тёмной не нужны. Другие оттенки смешивайте из этих переменных через `color-mix()`, как в примере. Остальных переменных в другой теме может не быть, поэтому указывайте для них запасное значение: `var(--radius, 10px)`.

Если стили нужны на каждой странице сайта, подключите файл блоком в месте [`HEAD`](admin-and-account.ru.md#покажите-блок-на-странице-сайта).

## Фотографии

Готовая галерея показывает фотографии по одной: посетитель листает их стрелками, точками, а на телефоне — пальцем. Положите две фотографии офиса в `modules/hours/public/` и добавьте галерею в блок `content` страницы:

```twig
<div class="hours-photos" data-gallery>
    {% embed '@Theme/_gallery.html.twig' with {slides: [{photo: 'front.jpg'}, {photo: 'hall.jpg'}]} only %}
        {% block slide %}<a href="{{ asset('bundles/hours/' ~ slide.photo) }}" data-zoom><img src="{{ asset('bundles/hours/' ~ slide.photo) }}" alt="{{ 'hours.photo'|trans }}" loading="lazy"></a>{% endblock %}
    {% endembed %}
</div>
```

Добавьте ключ `hours.photo` с текстом `Наш офис` и стили в файл `modules/hours/public/hours.css`:

```css
.hours-photos {
    display: grid;
    grid-template: "stage" "marks";
    max-width: 640px;
}

.hours-photos img {
    display: block;
    width: 100%;
}
```

- Внешнему тегу нужны атрибут `data-gallery` и сетка из двух областей: `stage` для фотографии и `marks` для точек. Чтобы поставить точки сбоку, измените сетку: `grid-template: "marks stage"`
- `slides` — список чего угодно, по одному элементу на фотографию. Элемент рисует блок `slide`. Если добавить элементу `label`, переводимый текст, программа чтения с экрана прочитает его на кнопке этой фотографии
- Чтобы вместо точек были маленькие картинки, нарисуйте их в блоке `mark` и передайте в `marks` имя класса для своих стилей
- `data-zoom` у ссылки на фотографию открывает её во всё окно. Это работает и без галереи, а внутри галереи посетитель листает и увеличенные фотографии

## Скрипты и содержимое с других сайтов

Свой скрипт положите в `public/` и подключите так же, как стили:

```twig
<script type="module" src="{{ asset('bundles/hours/hours.js') }}"></script>
```

Сайт запрещает браузеру выполнять скрипты, написанные прямо в странице, и загружать что-либо с других сайтов. Если кто-то сумеет вставить в страницу свой код, он не сработает. Поэтому не работает и `onclick="…"`, а скрипту внутри страницы нужно разрешение: `<script nonce="{{ script_nonce() }}">`.

Карту с дорогой к офису добавьте в файл `modules/hours/templates/page.html.twig`:

```twig
<iframe class="hours-map" src="https://yandex.ru/map-widget/v1/?ll=37.6177%2C55.7558&amp;z=16" title="{{ 'hours.map'|trans }}"></iframe>
```

Пока вместо карты пустое место, а в консоли браузера написано, что фрейм заблокирован. Разрешите адрес карты в файле `modules/hours/src/MapSource.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use AdzerCMS\Contracts\Ui\ContentSource;
use Symfony\Component\HttpFoundation\Request;

final readonly class MapSource implements ContentSource
{
    public function sources(Request $request): array
    {
        return HoursController::PAGE === $request->attributes->get('_route') ? [self::FRAME => ['https://yandex.ru']] : [];
    }
}
```

Благодаря условию карта разрешена только на странице с часами работы, остальные страницы остаются под защитой. Кроме `FRAME`, есть такие константы:

- `SCRIPT`, `STYLE`, `IMG` — скрипты, стили и картинки с другого сайта
- `CONNECT` — адреса, на которые отправляет запросы ваш скрипт
- `FORM` — адреса, на которые отправляется форма, например страница платёжной системы
- `WORKER` — адрес веб-воркера
- `FRAME_ANCESTORS` — сайты, которым можно показывать вашу страницу внутри фрейма

## Данные внешнего сервиса

Если страница при каждом открытии спрашивает другой сервис, человек ждёт, а когда сервис не работает, страница и вовсе не откроется. Берите ответ через `AdzerCMS\Core\Module\Snapshot`: страница сразу покажет сохранённый, а снова сайт спросит сервис уже после отправки страницы.

Покажем администратору праздники этого года. Их получает класс `modules/hours/src/Holidays.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Module\Snapshot;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Holidays
{
    private const KEY = 'hours.holidays';

    public function __construct(private HttpClientInterface $http, private Snapshot $snapshot)
    {
    }

    /** @return array{at: \DateTimeImmutable, rows: array<string, mixed>}|Refusal */
    public function listed(Request $request): array|Refusal
    {
        return $this->snapshot->answer(self::KEY, $request, function (): array|Refusal {
            try {
                $days = $this->http->request('GET', 'https://date.nager.at/api/v3/PublicHolidays/'.now()->format('Y').'/RU')->toArray();
            } catch (ExceptionInterface) {
                return new Refusal(t('hours.holidays.refused'));
            }

            return array_column($days, 'localName', 'date');
        });
    }
}
```

- Сайт снова спросит сервис, когда сохранённый ответ станет старше 15 минут. Чтобы изменить срок, передайте количество секунд четвёртым аргументом `answer()`
- Пока ничего не сохранено, страница ждёт сервис, но не дольше 10 секунд
- `Refusal` не сохраняется: следующая страница спросит снова

Передайте праздники странице в `DayOffController`:

```php
#[Route('', name: self::PAGE, methods: ['GET'])]
public function page(Request $request, Holidays $holidays): Response
{
    return $this->render('@Hours/admin/hours.html.twig', ['hours' => $this->settings, 'holidays' => $holidays->listed($request)]);
}
```

Покажите их в блоке `page` шаблона `modules/hours/templates/admin/hours.html.twig`:

```twig
{% include '@Hours/admin/_holidays.html.twig' %}
```

Шаблон блока — `modules/hours/templates/admin/_holidays.html.twig`:

```twig
{% import '@Theme/_refusal.html.twig' as refusals %}

<div id="holidays">
    {% include '@Theme/_rescan.html.twig' with {route: 'hours_admin_holidays', target: 'holidays'} only %}
    {% if holidays.rows is defined %}
        <p>{{ 'core.moment.day_time'|trans({at: holidays.at}) }}</p>
        <ul>
            {% for day, name in holidays.rows %}<li>{{ 'core.moment.day'|trans({at: date(day)}) }}: {{ name }}</li>{% endfor %}
        </ul>
    {% else %}
        {{ refusals.reason(holidays) }}
    {% endif %}
</div>
```

`@Theme/_rescan.html.twig` рисует кнопку «Обновить». Она запрашивает адрес маршрута `route` с заголовком `Snapshot::RESCAN`, по которому `answer()` сразу спрашивает сервис, и заменяет блок, `id` которого указан в `target`. Если у адреса есть параметры, передайте их в `params`.

Контроллер `modules/hours/src/Controller/Admin/HolidaysController.php` возвращает кнопке этот блок:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller\Admin;

use Acme\Hours\Holidays;
use AdzerCMS\Core\Account\Role;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HolidaysController extends AbstractController
{
    #[Route('/admin/hours/holidays', name: 'hours_admin_holidays', methods: ['GET'])]
    #[IsGranted(Role::ADMIN)]
    public function list(Request $request, Holidays $holidays): Response
    {
        return $this->render('@Hours/admin/_holidays.html.twig', ['holidays' => $holidays->listed($request)]);
    }
}
```

Если странице нужны ответы нескольких сервисов, спрашивайте их одновременно через `AdzerCMS\Core\Http\ConcurrentClient`. Здесь `$this->weather` — ещё один класс, похожий на `Holidays`:

```php
[$holidays, $weather] = $this->client->ask([
    fn (): array|Refusal => $this->holidays->listed($request),
    fn (): array|Refusal => $this->weather->listed($request),
]);
```

Пока одна функция ждёт свой сервис, остальные работают, а 10 секунд — общий срок для всех. Запросы отправляйте обычным `HttpClientInterface`.
