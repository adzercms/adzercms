# Документы PDF

[English](pdf.md) | Русский

Это руководство для разработчиков модулей. Вы сделаете в админке страницу с документом, который администратор печатает или скачивает файлом PDF. Так же делаются счета, билеты, договоры и отчёты.

Пример продолжает модуль `Hours` из руководства [«Свой модуль»](../module-development.ru.md). Допустим, компания вешает часы работы на дверь. Когда администратор добавляет на сайте короткий день, меняется и лист, и его остаётся только напечатать.

Документ вы пишете шаблоном Twig на HTML и CSS. Файл PDF из него делает отдельный модуль, конвертер. Конвертер на сайте один для всех документов, у AdzerCMS это модуль `dompdf`.

## 1. Включите конвертер

Модулю `dompdf` нужно расширение PHP `gd`. Установите модуль на сайт:

```sh
composer require adzercms/dompdf
```

Выберите его в файле `.env` сайта:

```dotenv
PDF_MODULE=Dompdf
```

В файле `modules/hours/composer.json` добавьте в `require` две строки. Первая означает «любой конвертер»: владелец сайта сможет взять другой. Вторая — пакет, который использует код ниже:

```json
"adzercms/pdf-implementation": "^1.0",
"symfony/translation-contracts": "^3.7"
```

Затем выполните `composer update acme/hours`. Если на сайте включат ваш модуль без конвертера, сборка остановится с сообщением `module "Hours" requires a module selected in PDF_MODULE`.

## 2. Напишите документ

Создайте файл `modules/hours/templates/sheet.html.twig`:

```twig
{% extends '@Core/document/page.html.twig' %}

{% block styles %}
h1 { margin: 0 0 8mm; font-size: 32px; line-height: 1.2; }
.hours { width: 100%; border-collapse: collapse; font-size: 20px; }
.hours td { padding: 3mm 0; border-bottom: 1px solid #ccc; }
{% endblock %}

{% block body %}
<div class="doc">
    <h1>{{ brand.title }}</h1>
    <table class="hours">
        {% for line in hours.lines %}<tr><td>{{ line }}</td></tr>{% endfor %}
        {% for day in short_days %}<tr><td>{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}</td></tr>{% endfor %}
    </table>
</div>
{% endblock %}
```

`@Core/document/page.html.twig` — пустой лист A4 с полями 12 мм. С темой сайта он не связан, поэтому все стили документа пишите в блоке `styles`. Класс `doc` задаёт шрифт, его размер и чёрный текст на белом. `brand.title` — название сайта из настроек.

## 3. Покажите документ и отдайте файл

Создайте файл `modules/hours/src/Controller/Admin/SheetController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller\Admin;

use Acme\Hours\HoursSettings;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Ui\PdfDocuments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/hours')]
#[IsGranted(Role::ADMIN)]
final class SheetController extends AbstractController
{
    public const PAGE = 'hours_admin_sheet';

    private const DOCUMENT = '@Hours/sheet.html.twig';

    public function __construct(
        private readonly HoursSettings $settings,
        private readonly ShortDayRepository $days,
        private readonly PdfDocuments $documents,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/sheet', name: self::PAGE, methods: ['GET'])]
    public function page(): Response
    {
        return $this->render('@Hours/admin/sheet.html.twig', $this->data());
    }

    #[Route('/sheet.pdf', name: 'hours_admin_sheet_file', methods: ['GET'])]
    public function pdf(): Response
    {
        return PdfDocuments::response($this->documents->file(self::DOCUMENT, $this->data()), $this->name());
    }

    private function name(): string
    {
        return $this->translator->trans('hours.title').'.pdf';
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return [
            'hours' => $this->settings,
            'short_days' => $this->days->upcoming(),
        ];
    }
}
```

- `file()` получает шаблон и его переменные, а возвращает содержимое файла PDF
- `PdfDocuments::response()` отправляет файл браузеру под именем, которое вы укажете. Имя может быть на любом языке. Браузер откроет файл во вкладке. Чтобы он сразу сохранил файл, передайте третьим аргументом `HeaderUtils::DISPOSITION_ATTACHMENT` из Symfony

Страница, на которой виден документ, — `modules/hours/templates/admin/sheet.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.sheet.title'|trans }}{% endblock %}

{% block actions %}
    <button type="button" class="secondary" data-print="#sheet">{{ 'hours.sheet.print'|trans }}</button>
    <a class="button" href="{{ path('hours_admin_sheet_file') }}">{{ 'hours.sheet.download'|trans }}</a>
{% endblock %}

{% block page %}
<div class="doc-sheet">
    <iframe id="sheet" title="{{ 'hours.sheet.title'|trans }}" data-fit srcdoc="{{ include('@Hours/sheet.html.twig')|e }}"></iframe>
</div>
{% endblock %}
```

Документ стоит в `iframe`, поэтому стили админки его не меняют. `data-fit` делает `iframe` высотой с документ. Кнопка с `data-print="#sheet"` печатает только документ, без меню и кнопок.

Добавьте ссылку на эту страницу в блок `actions` шаблона `modules/hours/templates/admin/hours.html.twig`:

```twig
<a class="button secondary" href="{{ path('hours_admin_sheet') }}">{{ 'hours.sheet.title'|trans }}</a>
```

Тексты:

| Ключ | Текст |
|---|---|
| `hours.sheet.title` | Лист на дверь |
| `hours.sheet.print` | Печать |
| `hours.sheet.download` | Скачать PDF |

## 4. Проверьте

1. Откройте в админке «Часы работы» и нажмите «Лист на дверь». На странице — название сайта, часы работы и короткие дни.
2. Нажмите «Печать». Откроется окно печати браузера с этим листом.
3. Нажмите «Скачать PDF». Браузер откроет файл `Часы работы.pdf`.

То же проверит тест `modules/hours/tests/SheetTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class SheetTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-24');
        [$field] = self::service(HoursSettings::class)->settingFields();
        self::service(Settings::class)->save($field, 'Mon–Fri 10:00–20:00');
        $this->em->persist(new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00'));
        $this->em->flush();
    }

    public function testSheetHasTheHoursAndComesAsPdf(): void
    {
        $this->admin();

        $sheet = new Crawler((string) $this->arrive('/admin/hours/sheet')->filter('#sheet')->attr('srcdoc'));
        self::assertSame(['Mon–Fri 10:00–20:00', 'December 31: 10:00–15:00'], $sheet->filter('.hours td')->extract(['_text']));

        $this->client->request('GET', '/admin/hours/sheet.pdf');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }
}
```

Текст внутри файла PDF сжат, поэтому часы работы тест ищет на странице, а о файле проверяет только, что это PDF.

## Добавьте логотип, QR-код или фото

Картинки по ссылке конвертер не скачивает: вместо `<img src="https://…">` в файл попадёт текст из `alt`. Вставьте в `src` саму картинку адресом `data:`. Такие адреса создаёт ядро.

Допустим, на листе нужны логотип компании и QR-код, который открывает страницу с часами работы. Логотип уже есть в настройках, на странице «Фирменный стиль». Вставьте его в `modules/hours/templates/sheet.html.twig` над заголовком, а QR-код — под таблицей:

```twig
{% if brand.paperLogo %}<img class="logo" src="{{ brand.paperLogo }}" alt="">{% endif %}
```

```twig
<img class="qr" src="{{ qr }}" alt="">
```

Размер картинок укажите в блоке `styles` в миллиметрах, тогда он будет одинаковым и на бумаге, и в файле:

```css
.logo { max-width: 60mm; max-height: 20mm; }
.qr { width: 30mm; height: 30mm; margin-top: 8mm; }
```

QR-код создаёт контроллер. Добавьте ещё один параметр в его конструктор и ещё одну строку в `data()`:

```php
use Acme\Hours\Controller\HoursController;
use AdzerCMS\Core\Ui\QrImage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
```

```php
private readonly QrImage $qr,
```

```php
'qr' => $this->qr->dataUri($this->generateUrl(HoursController::PAGE, [], UrlGeneratorInterface::ABSOLUTE_URL)),
```

Другие картинки:

- файл из каталога `modules/hours/public/`, например печать: `asset_data('bundles/hours/stamp.png')` в шаблоне
- фото из настройки типа [`Type::Photo`](data.ru.md#добавьте-настройки-других-типов): `AdzerCMS\Core\Setting\Images::dataUri($field)`
- фото, которое ваш модуль сохранил через `AdzerCMS\Core\Photo\Photos`: `dataUri($place, $name)` того же класса

## Измените лист

Эти правила пишите в блоке `styles` документа:

- Другой размер листа: `@page { size: A5; }` или `@page { size: A4 landscape; }`
- Колонки: сверстайте их таблицей. Flexbox и grid Dompdf не поддерживает и ставит такие блоки друг под другом. Если без них не обойтись, подключите [другой конвертер](services.ru.md#создавайте-pdf-другим-способом)
- Блок с нового листа: `page-break-before: always`
- Таблица на несколько листов: поместите её заголовки в `<thead>`, и с них начнётся каждый лист

### Пронумеруйте листы

Поставьте нижнюю строку перед блоком с документом, прямо внутри блока `body`, иначе она появится только на первом листе:

```twig
<div class="doc footer">{{ brand.title }}, <span class="number"></span></div>
```

```css
@page { margin-bottom: 20mm; }
.footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; }
.number::before { content: counter(page); }
@media print { .footer { display: none; } }
```

Строка стоит на нижнем поле, поэтому поле здесь больше. В админке документ показан без полей, и строки не видно. Последнее правило убирает её, когда администратор нажимает «Печать»: Chrome вместо номера пишет 0. В файле PDF строка остаётся, потому что правила `@media print` Dompdf пропускает. Сколько всего листов, Dompdf не знает, поэтому «1 из 5» написать не получится.

### Возьмите шрифт компании

Браузер показывает документ шрифтом Arial, а Dompdf берёт DejaVu Sans. Буквы у него шире, поэтому вёрстку проверяйте в файле PDF. Эмодзи в DejaVu Sans нет: вместо них будут пустые квадраты.

Чтобы набрать заголовки шрифтом компании, положите его файл TTF в каталог `modules/hours/public/`:

```css
@font-face {
    font-family: Brand;
    src: url("{{ asset('bundles/hours/brand.ttf') }}") format("truetype"), url("{{ asset_data('bundles/hours/brand.ttf') }}") format("truetype");
}
h1 { font-family: Brand; font-weight: normal; }
```

Первый адрес возьмёт браузер, второй — конвертер. Для жирного текста нужен отдельный файл шрифта, поэтому у заголовка указано `font-weight: normal`.

### Приспособьте документ к телефону

На телефоне документ шириной с экран. Если он не помещается, измените его для узких экранов:

```css
@media screen and (max-width: 600px) { .hours { font-size: 16px; } }
```

Dompdf тоже применит это правило, если лист без полей уже 600 пикселей. Ширина листа A4 — 703 пикселя, и правило его не затронет. Ширина листа A5 — 468 пикселей, поэтому для него напишите в правиле `400px`.

## Отправьте документ по почте

Допустим, у компании несколько офисов, и администратор каждого вешает лист на свою дверь. Добавьте кнопку «Отправить администраторам». Сначала [назовите событие](notifications.ru.md#1-назовите-событие) в `HoursEvent`:

```php
case Sheet = 'hours.event.sheet';
```

```php
self::Sheet => '@Hours/notice/sheet',
```

Письмо — `modules/hours/templates/notice/sheet.html.twig`. Шаблон для SMS и мессенджеров не нужен, файлов они не принимают:

```twig
{% extends '@Core/notice/_layout.html.twig' %}

{% block subject %}{{ brand.title }}: {{ 'hours.event.sheet'|trans }}{% endblock %}

{% block text %}
{{ 'hours.sheet.attached'|trans }}
{% endblock %}

{% block content %}
<h2>{{ 'hours.event.sheet'|trans }}</h2>
<p>{{ 'hours.sheet.attached'|trans }}</p>
{% endblock %}
```

Затем добавьте метод в `SheetController`:

```php
#[Route('/sheet/mail', name: 'hours_admin_sheet_mail', methods: ['POST'])]
public function mail(UserRepository $users, Notifier $notifier, Language $language): Response
{
    foreach ($users->admins() as $user) {
        $sheet = $language->speak($user, fn (): Attachment => new Attachment(
            $this->name(),
            PdfDocuments::MIME,
            $this->documents->file(self::DOCUMENT, $this->data()),
        ));
        $notifier->notifyMail($user, HoursEvent::Sheet, [], [$sheet]);
    }
    $this->addFlash('success', t('hours.sheet.sent'));

    return $this->redirectToRoute(self::PAGE);
}
```

Он использует эти классы:

```php
use Acme\Hours\HoursEvent;
use AdzerCMS\Core\Notice\Attachment;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Language;

use function Symfony\Component\Translation\t;
```

Документ выходит на языке человека, который открыл страницу. Здесь кнопку нажимает один администратор, а письма получают другие, поэтому документ создаётся внутри `Language::speak()`: метод переключает сайт на язык получателя, а потом обратно.

Кнопку добавьте в блок `actions` шаблона `modules/hours/templates/admin/sheet.html.twig`:

```twig
<form method="post" action="{{ path('hours_admin_sheet_mail') }}">
    {{ csrf_field() }}
    <button type="submit" class="secondary">{{ 'hours.sheet.mail'|trans }}</button>
</form>
```

| Ключ | Текст |
|---|---|
| `hours.event.sheet` | Новый лист с часами работы |
| `hours.sheet.attached` | Лист с часами работы приложен к письму. Распечатайте его и повесьте на дверь. |
| `hours.sheet.mail` | Отправить администраторам |
| `hours.sheet.sent` | Лист отправлен |

## Отдайте клиенту его собственный документ

Билет или счёт клиент открывает по адресу с номером, например `/cabinet/tickets/15.pdf`. Сравните владельца записи с пользователем, который открыл страницу, и всем остальным отвечайте исключением `createNotFoundException()`. Иначе клиент заменит 15 на 16 и прочитает чужой документ.

Выданный документ меняться не должен. Допустим, счёт выставили в марте, а в апреле компания переехала. Если шаблон берёт адрес из настроек, мартовский счёт выйдет с новым адресом. Когда выдаёте документ, сохраняйте в записи всё, что в нём напечатано. Так хранит реквизиты обеих сторон [счёт модуля `invoices`](../../packages/invoices/src/Entity/Invoice.php).

## Если модуль работает и без PDF

Часы работы полезны и без печатного листа. Если вы не хотите, чтобы каждому сайту пришлось ставить конвертер, уберите `adzercms/pdf-implementation` из `require`, добавьте `adzercms/dompdf` в `suggest` и прячьте ссылку, когда конвертера нет. Есть ли он на сайте, узнайте в `modules/hours/src/Controller/Admin/DayOffController.php`:

```php
public function page(PdfDocuments $documents): Response
{
    return $this->render('@Hours/admin/hours.html.twig', ['hours' => $this->settings, 'sheet' => $documents->available()]);
}
```

И поставьте ссылку под условие:

```twig
{% if sheet %}
    <a class="button secondary" href="{{ path('hours_admin_sheet') }}">{{ 'hours.sheet.title'|trans }}</a>
{% endif %}
```

Без конвертера `file()` остановится с ошибкой, поэтому сделайте то же везде, где предлагаете документ. Тестам конвертер нужен в любом случае: добавьте `adzercms/dompdf` в `require-dev` модуля и выполните `composer require --dev adzercms/dompdf` на сайте, где его ещё нет.
