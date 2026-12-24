# Дайте сайту свой дизайн

[English](site-design.md) | Русский

Это руководство для веб-дизайнеров и разработчиков, которые знают HTML, CSS и Twig. Вы напишете модуль, который меняет вид публичного сайта: шапку, подвал, шрифты, страницы других модулей и блоки, из которых владелец собирает страницы. В личном кабинете вы замените [шапку](#оставьте-шапку-в-личном-кабинете). Остальное в кабинете и вся админка сохранят свой вид, о них рассказано [в конце](#измените-и-вид-админки).

Кое-что меняется без модуля. Название, логотип, основной цвет и текст подвала владелец задаёт в разделе «Настройки», «Фирменный стиль», а страницы собирает из готовых блоков в разделе «Сайт». Если этого хватает, модуль писать не нужно.

Если вы ещё не написали ни одного модуля, просмотрите [первый модуль](../module-development.ru.md#первый-модуль): там рассказано, как создать модуль, добавить тексты и запустить тесты.

## Создайте модуль

Создайте модуль `acme/coral` из шаблона, как [первый модуль](../module-development.ru.md#1-создайте-модуль-из-шаблона), и назовите его `Дизайн «Коралл»`. Шаблон создаёт модуль, который добавляет сайту функцию, поэтому укажите в двух местах, что это дизайн.

В файле `modules/coral/src/CoralBundle.php` измените то, что возвращает `kind()`:

```php
public static function kind(): Kind
{
    return CoreKind::Design;
}
```

В файле `modules/coral/composer.json` допишите в `require` три пакета, а после него — раздел:

```json
"adzercms/pages": "^1.0",
"adzercms/theme-implementation": "^1.0",
"symfony/asset": "7.4.*",
```

```json
"provide": {
    "adzercms/design-implementation": "1.0.0"
},
```

`1.0.0` — версия интерфейсов AdzerCMS, а не вашего модуля, поэтому с новыми версиями модуля её не меняйте. Пакет `adzercms/pages` понадобится для [своего блока](#добавьте-свой-блок), остальные два — шаблонам. Шаблоны проверка не читает, поэтому назовите `symfony/asset` в файле [`composer-dependency-analyser.php`](../module-development.ru.md#зависимости).

Установите модуль командой `composer require acme/coral:@dev` и включите его в `.env`. Дизайн на сайте один, и у него своя переменная:

```dotenv
DESIGN_MODULE=Coral
```

Чтобы вернуть обычный вид, оставьте переменную пустой: `DESIGN_MODULE=`.

## Нарисуйте шапку и подвал

Каждая страница публичного сайта рисуется внутри шаблона `@Design/layout.html.twig`. Пока в вашем модуле нет такого файла, сайт берёт его из темы. Создайте `modules/coral/templates/layout.html.twig`. Он берёт страницу темы и заменяет в ней две части:

```twig
{% extends '@Theme/site/layout.html.twig' %}

{% block styles %}{{ parent() }}<link rel="stylesheet" href="{{ asset('bundles/coral/coral.css') }}">{% endblock %}

{% block header %}
<!--noindex--><header class="coral-header" data-nosnippet>
    <a class="coral-logo" href="{{ site_root() }}">{% include '@Theme/_brand.html.twig' with {scheme: constant('AdzerCMS\\Core\\Account\\Theme::Dark')} %}</a>
    <nav class="coral-menu">
        {% for link in site_menu() %}
            <a href="{{ link.url }}"{% if link.current %} aria-current="page"{% endif %}{% if link.external %} target="_blank" rel="noopener"{% endif %}>{{ link.label }}{% if link.count %} ({{ link.count }}){% endif %}</a>
        {% endfor %}
        {% include '@Theme/_languages.html.twig' with {links: zone_links(), class: 'coral-language'} only %}
    </nav>
    {% if brand.cabinetUrl %}
        <a class="button" href="{{ brand.cabinetUrl }}" target="_blank" rel="noopener">{{ 'theme.site.cabinet'|trans }}</a>
    {% else %}
        {% include '@Theme/_entry.html.twig' %}
    {% endif %}
</header><!--/noindex-->
{% endblock %}

{% block footer %}
<!--noindex--><footer class="coral-footer" data-nosnippet>
    {% if brand.footer %}<div class="prose">{{ brand.footer|markup }}</div>{% endif %}
    <p>© {{ brand.years }} {{ brand.title }}</p>
</footer><!--/noindex-->
{% endblock %}
```

- `@Theme/_brand.html.twig` показывает логотип и название сайта. Наша шапка тёмная и в светлой, и в тёмной теме, поэтому `scheme` просит логотип для тёмной. Если фон вашей шапки меняется вместе с темой, не передавайте `scheme`
- `site_menu()` возвращает ссылки меню в том порядке, который владелец задал в разделе «Сайт», на вкладке «Меню». У ссылки есть `label`, `url`, `current` у открытой сейчас страницы, `external` у другого сайта, `count`, например число товаров в корзине, и `icon`. Чтобы нарисовать значок, напишите `{% import '@Theme/_icons.html.twig' as icon %}` и `{{ icon.glyph(link.icon) }}`
- `@Theme/_languages.html.twig` показывает ссылки на другие языки, если в [`SITE_ZONES`](../installation.ru.md#дополнительные-настройки) у сайта несколько адресов. Ссылка открывает ту же страницу на адресе этого языка, и вошедший клиент остаётся там вошедшим. На сайте с одним адресом шаблон ничего не выводит. Чтобы поставить перед названием языка значок глобуса, передайте `glyph: true`
- `@Theme/_entry.html.twig` показывает посетителю кнопку «Войти», а клиенту — меню с аватаром. Чтобы нарисовать их по-своему, подключите шаблон через `embed` и замените его блоки `login` и `account`
- `brand.cabinetUrl` заполнен, когда клиенты входят на другом сайте компании. Тогда кнопка ведёт туда
- `brand.footer` — текст из настройки «Подвал сайта», `brand.years` — текущий год или годы, начиная с заданного владельцем
- `<!--noindex-->` и `data-nosnippet` просят поисковики не показывать меню и подвал в тексте результатов

Шапку рисуйте только в блоке `header`, подвал — только в блоке `footer`. Владелец может отметить у страницы «Без шапки сайта» или «Без подвала сайта», и тогда сайт убирает этот блок.

## Выберите шрифты, цвета и размеры

Положите стили в файл `modules/coral/public/coral.css`:

```css
.site {
    --font-display: Georgia, 'Times New Roman', serif;
    --radius: 4px;
    --radius-lg: 4px;
    --pinned: 72px;
}

.site-heading { font-family: var(--font-display); }

.coral-header {
    --surface: #b93a26;
    --text: #fff;
    position: sticky;
    top: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 24px;
    height: var(--pinned);
    padding: 0 24px;
    background: var(--surface);
    color: var(--text);
}

.coral-logo { color: inherit; font: 700 24px var(--font-display); }
.coral-menu { display: flex; flex: 1; gap: 20px; overflow-x: auto; }
.coral-menu a { color: inherit; white-space: nowrap; }
.coral-menu a[aria-current] { text-decoration: underline; }

.coral-footer { padding: 40px 24px; border-top: 4px solid #b93a26; text-align: center; }
.coral-footer .prose { max-width: none; }
```

Откройте сайт в [режиме разработки](../module-development.ru.md#3-запустите-сайт-в-режиме-разработки). Коралловая шапка появилась на каждой публичной странице: на главной, в магазине, на странице с часами работы и даже на странице «Страница не найдена». Их шаблоны вы не меняли: шапку каждая страница берёт из дизайна.

Стили страниц зависят от нескольких переменных, и задаёт их дизайн:

- Цвета лежат в [переменных, которые есть в любой теме](page-elements.ru.md#свои-стили), например `--surface` и `--text`. Задайте элементу другие значения, как у `.coral-header`, и всё внутри него сменит цвет. `--primary` — основной цвет, который владелец выбрал в разделе «Фирменный стиль»
- `--font` — шрифт текста, `--font-display` — шрифт заголовков. Берите в своих стилях шрифт только из этих переменных. Когда владелец в конструкторе страниц выбирает для одного блока другой шрифт, конструктор меняет в этом блоке обе переменные
- `--pinned` — высота шапки, которая остаётся наверху при прокрутке. Владелец может закрепить блок у верхнего края окна, и блок остановится под шапкой. Если ваша шапка уезжает вместе со страницей, не задавайте переменную. Закрепляйте шапку через `position: sticky`: когда сайт открывает администратор, над шапкой стоит панель со ссылками в админку, и шапка с `position: fixed` её закроет
- `--docked` — высота панели у нижнего края окна, например меню на телефоне. Блоки, закреплённые внизу, встанут над ней

Файлы своего шрифта положите в `modules/coral/public/` и опишите его через `@font-face`. Шрифт с другого сайта браузер не загрузит: сайт запрещает это ради безопасности.

Кнопки оформляйте по классу `button`, менее важные — по `button secondary`. Страницы всех модулей ставят эти классы и ссылкам, и кнопкам форм. Тег `button` без класса — это, например, стрелка галереи фотографий, и стиль для тега её испортит.

## Оставьте шапку в личном кабинете

Клиент открывает личный кабинет и видит там шапку темы, в которой нет меню сайта. Чтобы оставить свою шапку, создайте `modules/coral/templates/cabinet.html.twig`. Он берёт страницу кабинета и заменяет в ней шапку:

```twig
{% extends '@Theme/base.html.twig' %}

{% block styles %}{{ parent() }}<link rel="stylesheet" href="{{ asset('bundles/coral/coral.css') }}">{% endblock %}

{% block bodyclass %}coral-cabinet{% endblock %}

{% block header %}
{% import '@Theme/_icons.html.twig' as icon %}
<!--noindex--><header class="coral-header" data-nosnippet>
    <label class="menu-toggle" for="sidebar-toggle" aria-label="{{ 'theme.menu'|trans }}">{{ icon.glyph('menu') }}</label>
    <a class="coral-logo" href="{{ site_root() }}">{% include '@Theme/_brand.html.twig' with {scheme: constant('AdzerCMS\\Core\\Account\\Theme::Dark')} %}</a>
    <nav class="coral-menu">
        {% for link in site_menu() %}<a href="{{ link.url }}">{{ link.label }}</a>{% endfor %}
    </nav>
    {% include '@Theme/_theme.html.twig' %}
    {{ block('header_side') }}
</header><!--/noindex-->
{% endblock %}
```

Допишите в `modules/coral/public/coral.css` две строки:

```css
.coral-cabinet { --font-display: Georgia, 'Times New Roman', serif; --pinned: 72px; }
.coral-cabinet .coral-header { top: var(--impersonate-height); color-scheme: dark; }
```

- `label` с `for="sidebar-toggle"` — кнопка меню на телефоне: она открывает разделы кабинета. Без неё клиент с телефоном в разделы не попадёт. На широком экране кнопка скрыта, а разделы стоят слева
- `@Theme/_theme.html.twig` — кнопка, которая переключает светлую и тёмную тему
- `block('header_side')` рисует аватар с меню и то, что добавили в шапку модули, например баланс
- `--pinned` говорит разделам, где остановиться при прокрутке. Если ваша шапка уезжает вместе со страницей, напишите `--pinned: 0px`
- `--impersonate-height` — высота полосы, которую администратор видит наверху, когда вошёл под клиентом. В остальное время она равна нулю
- `color-scheme: dark` включает у баланса и кнопок в шапке тёмные цвета, чтобы они читались на коралловом фоне

Если понадобится, замените ещё два блока: `nav_end` добавляет под разделами ваши ссылки, `bottom` заменяет панель внизу экрана телефона.

В админке остаётся шапка темы. В кабинете она тоже остаётся, если в [`SITE_URI`](../installation.ru.md#дополнительные-настройки) у сайта указан отдельный адрес.

## Измените страницу другого модуля

Допустим, владелец добавил на главную блок «Преимущества». Модуль `pages` рисует его карточками, а вам нужен нумерованный список. Повторите путь исходного шаблона, [`packages/pages/templates/blocks/advantages.html.twig`](../../packages/pages/templates/blocks/advantages.html.twig), в каталоге `templates/bundles/` своего модуля, после имени бандла. Получится `modules/coral/templates/bundles/PagesBundle/blocks/advantages.html.twig`:

```twig
<section class="coral-steps" id="{{ id }}">
    {% if values.title %}<h{{ level }} class="site-heading"{{ field_mark(values.title) }}>{{ values.title }}</h{{ level }}>{% endif %}
    <ol>
        {% for point in values.points %}
            <li>
                <h{{ level + 1 }}{{ field_mark(point.title) }}>{{ point.title }}</h{{ level + 1 }}>
                <p{{ field_mark(point.text) }}>{{ point.text|nl2br }}</p>
            </li>
        {% endfor %}
    </ol>
</section>
```

Допишите стили списка в `modules/coral/public/coral.css`:

```css
.coral-steps { max-width: 720px; margin: 0 auto; padding: 40px 24px; }
.coral-steps li::marker { color: #b93a26; font: 700 24px var(--font-display); }
```

Так меняется любой шаблон любого модуля: карточка товара — `modules/coral/templates/bundles/ShopBundle/_cards.html.twig`, страница «Страница не найдена» — `modules/coral/templates/bundles/ThemeBundle/error.html.twig`. Если такого модуля на сайте нет, файл ничему не мешает.

- Чтобы дополнить исходный шаблон, а не писать его заново, подключите его по имени с восклицательным знаком: `{% include '@!Pages/blocks/advantages.html.twig' %}`
- После обновления модуля сравните свой файл с новым исходным. Сайт продолжает рисовать ваш, поэтому новое поле или исправление из исходного само на страницу не попадёт

У шаблона блока есть ещё два правила:

- Поставьте `id="{{ id }}"` на внешний тег. По нему конструктор страниц находит блок, которому владелец задаёт фон, шрифт или отступ
- Поставьте `{{ field_mark(value) }}` на тег, в котором лежит текст одного поля и больше ничего. В конструкторе страниц владелец нажимает на такой текст и правит его прямо на странице. Посетители лишнего кода не получают

## Добавьте свой блок

Допустим, в дизайне есть ряд крупных цифр, «14 видов хлеба, 3 400 буханок в день», и ни один готовый блок на него не похож. Добавьте свой, и владелец введёт цифры в конструкторе страниц. Создайте `modules/coral/src/Figures.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Coral;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Pages\Album;
use AdzerCMS\Pages\Block;
use AdzerCMS\Pages\Category;
use AdzerCMS\Pages\Equipped;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Figures implements Block, Equipped
{
    public function key(): string
    {
        return 'coral_figures';
    }

    public function label(): TranslatableInterface
    {
        return t('coral.figures.name');
    }

    public function category(): Category
    {
        return Category::Content;
    }

    public function icon(): string
    {
        return 'numbers';
    }

    public function fields(): array
    {
        return [
            new Field(self::TITLE, t('coral.figures.title')),
            new Field('figures', t('coral.figures.list'), Type::Rows, fields: [
                new Field('number', t('coral.figures.number')),
                new Field('caption', t('coral.figures.caption')),
            ]),
        ];
    }

    public function template(): string
    {
        return '@Coral/blocks/figures.html.twig';
    }

    public function head(): string
    {
        return '@Coral/blocks/_figures_head.html.twig';
    }

    public function data(array $values, Album $album): array
    {
        return [];
    }

    public function schema(array $values): ?array
    {
        return null;
    }

    public function sources(): array
    {
        return [];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return null;
    }
}
```

- `key()` — имя, под которым сайт хранит блок. Начните его с имени своего модуля: если ключ двух блоков совпадёт, страницы не откроются. Позже ключ не меняйте, иначе уже добавленные блоки исчезнут со страниц
- `label()`, `category()` и `icon()` определяют, где владелец найдёт блок: его название, группу (`Content`, `Contact` или `Offer`) и значок из [`packages/theme/templates/_icons.html.twig`](../../packages/theme/templates/_icons.html.twig). Чтобы блок стоял в группе раньше других, добавьте классу атрибут `#[AsTaggedItem(priority: 40)]`: блок с большим числом идёт первым
- `fields()` перечисляет, что заполняет владелец. Типы те же, что у [настроек](data.ru.md#добавьте-настройки-других-типов), `Type::Photo` — картинка. Заголовок кладите в поле с именем `self::TITLE`: если блок стоит на странице первым, сайт сделает его заголовок главным
- `data()` возвращает то, что нужно шаблону кроме полей, например товары из базы данных. В шаблоне это `data`
- `sources()` перечисляет классы записей, которые показывает блок. Когда такая запись меняется, поисковики узнают, что изменилась и страница
- `schema()` возвращает описание блока для поисковиков по [schema.org](https://schema.org), а если описывать нечего — `null`
- `check()` возвращает `Refusal` с причиной, если владелец ввёл неверное значение

Шаблон — `modules/coral/templates/blocks/figures.html.twig`. Значения полей лежат в `values`, а `level` — уровень заголовка:

```twig
<section class="coral-figures" id="{{ id }}">
    {% if values.title %}<h{{ level }} class="site-heading"{{ field_mark(values.title) }}>{{ values.title }}</h{{ level }}>{% endif %}
    <ul>
        {% for figure in values.figures %}
            <li><strong{{ field_mark(figure.number) }}>{{ figure.number }}</strong> <span{{ field_mark(figure.caption) }}>{{ figure.caption }}</span></li>
        {% endfor %}
    </ul>
</section>
```

Интерфейс `Equipped` с методом `head()` нужен блоку, у которого есть свои стили или скрипт. Сайт подключает их только на страницах с этим блоком. Создайте `modules/coral/templates/blocks/_figures_head.html.twig`:

```twig
<link rel="stylesheet" href="{{ asset('bundles/coral/figures.css') }}">
```

И стили, `modules/coral/public/figures.css`:

```css
.coral-figures { padding: 40px 24px; }
.coral-figures ul { display: flex; flex-wrap: wrap; justify-content: center; gap: 24px 64px; margin: 0; padding: 0; list-style: none; text-align: center; }
.coral-figures strong { display: block; color: var(--primary-text); font: 700 48px var(--font-display); }
```

[Добавьте тексты](../module-development.ru.md#6-напишите-тексты): `coral.figures.name` — `Цифры`, `coral.figures.title` — `Заголовок`, `coral.figures.list` — `Цифры`, `coral.figures.number` — `Число`, `coral.figures.caption` — `Подпись`. Откройте в админке раздел «Сайт», выберите страницу и добавьте на неё блок «Цифры». Если включён модуль `builder`, блок есть и в конструкторе страниц, среди блоков группы «Содержание».

## Напишите тест

Тест открывает главную страницу с вашим блоком, `modules/coral/tests/CoralTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Coral\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;

final class CoralTest extends SchemaTestCase
{
    public function testHomePageHasCoralHeaderAndFigures(): void
    {
        $page = new Page('Bakery', '/');
        $page->edit('Bakery', '/', null, true, null);
        $this->em->persist($page);
        $this->em->persist(new PageBlock($page, 'coral_figures', [
            'title' => 'Fresh bread',
            'figures' => '[{"number":"14","caption":"kinds of bread"}]',
        ]));
        $this->em->flush();

        $home = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $home->filter('.coral-header'));
        self::assertSame('14 kinds of bread', $home->filter('.coral-figures li')->text());
    }
}
```

[Сообщите сайту о тестах](../module-development.ru.md#9-напишите-тест) и запустите `bin/phpunit --testsuite Coral`. Затем посмотрите страницы своими глазами: на широком экране, на телефоне, в тёмной теме и с длинным меню.

## Дайте странице своё меню

Допустим, страница вашего модуля рассказывает об одной услуге, и меню всего сайта только отвлекает. Передайте странице другие ссылки в её контроллере, перед `render()`:

```php
SiteNav::replace($request, [
    new SiteLink($translator->trans('hours.title'), $this->generateUrl(HoursController::PAGE)),
]);
```

Классы — `AdzerCMS\Core\Ui\SiteNav` и `AdzerCMS\Contracts\Ui\SiteLink`. На этой странице `site_menu()` вернёт эти ссылки, поэтому меню сменится в любом дизайне. У остальных страниц останется меню сайта.

Если на сайте нет модуля `pages`, порядок меню никто не задаёт, и ссылки модулей стоят по [весу](../module-development.ru.md#7-добавьте-ссылку-в-меню). Чтобы задать другой порядок, реализуйте `AdzerCMS\Contracts\Ui\SiteMenu`. Метод `arrange()` получает ссылки всех модулей и возвращает их в вашем порядке. Ключ ссылки — имя её маршрута. Если у ссылки есть параметры и якорь, они идут следом: `shop_category?id=5#new`.

## Нарисуйте страницу с нуля

Всё, что описано выше, берёт страницу темы с её стилями и меняет в ней часть. Если у вашего дизайна с темой нет ничего общего, напишите всю страницу сами. Это больше работы: магазин, формы и другие страницы модулей рассчитаны на стили темы, и без них вам придётся оформить каждую страницу сайта.

Например, вся страница другого дизайна, `modules/mint/templates/layout.html.twig`:

```twig
<!DOCTYPE html>
<html lang="{{ app.request.locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{% if page_head().title %}{{ page_head().title }}{% else %}{% block title %}{{ brand.title }}{% endblock %}{% endif %}{{ brand.titleEnding }}</title>
    {% if brand.icon %}<link rel="icon" href="{{ brand.icon }}">{% endif %}
    {% include '@Theme/_components.html.twig' only %}
    {% block styles %}<link rel="stylesheet" href="{{ asset('bundles/mint/mint.css') }}">{% endblock %}
    {{ importmap('mint', {nonce: script_nonce()}) }}
    {% for part in fragments('head') %}{% include part.template with part.context only %}{% endfor %}
    {% block meta %}{% endblock %}
</head>
<body>
{% include '@Theme/_site_panel.html.twig' only %}
{% block header %}
<header>
    <a href="{{ site_root() }}">{{ brand.title }}</a>
    {% for link in site_menu() %}<a href="{{ link.url }}"{% if link.current %} aria-current="page"{% endif %}>{{ link.label }}</a>{% endfor %}
    {% include '@Theme/_entry.html.twig' %}
</header>
{% endblock %}
<main>{% block page %}{% endblock %}</main>
{% block footer %}
<footer>© {{ brand.years }} {{ brand.title }}</footer>
{% endblock %}
{% include '@Theme/_toasts.html.twig' %}
{% for part in fragments('end', app.user ? app.user.id : null) %}{% include part.template with part.context only %}{% endfor %}
</body>
</html>
```

Сохраните все части этого шаблона, на них рассчитывают страницы других модулей:

- Блоки `title`, `styles`, `meta`, `header`, `page` и `footer`. Их заполняют страницы: `page` — содержимым, `styles` — своими стилями, `meta` — тегами для поисковиков
- `page_head().title` — заголовок, который владелец дал странице в разделе «Сайт», на вкладке «SEO», `brand.titleEnding` — общее окончание всех заголовков из раздела «Фирменный стиль»
- `@Theme/_components.html.twig` подключает стили галереи, увеличенной фотографии и подсказок. Он стоит раньше ваших стилей, чтобы вы могли их изменить
- `@Theme/_site_panel.html.twig` показывает администратору панель с кнопкой «Изменить» для открытой страницы и ссылками на разделы админки. Посетитель этой панели не получает. Стили и скрипт у панели свои, поэтому оформлять её в дизайне не нужно
- `fragments('head')` и `fragments('end')` — [места](admin-and-account.ru.md#покажите-блок-на-странице-сайта), куда модули добавляют счётчик посещений или уведомление о cookie
- `@Theme/_toasts.html.twig` содержит сообщения о том, что сделал посетитель, например «Добавлено в корзину». Их показывает скрипт

Скрипт дизайна — `modules/mint/public/mint.js`. Первые две строки включают фотографии и подсказки:

```js
import 'adzercms/photos';
import 'adzercms/tips';
import {showToasts} from 'adzercms/toasts';

showToasts();
```

Дайте скрипту имя в файле `modules/mint/importmap.php`, и `importmap('mint')` в шаблоне его подключит:

```php
<?php

return [
    'mint' => ['path' => 'bundles/mint/mint.js', 'entrypoint' => true],
];
```

Функции `importmap()` нужен пакет `symfony/asset-mapper`: допишите его в `require` и в `composer-dependency-analyser.php` рядом с `symfony/asset`.

В своих стилях задайте [переменные, которые есть в любой теме](page-elements.ru.md#свои-стили), а ещё `--font`, `--font-display`, `--radius`, `--radius-lg` и `--backdrop` — цвет позади увеличенной фотографии. Из них берут цвета и размеры блоки других модулей.

## Измените и вид админки

Админка, личный кабинет и обычные стили публичного сайта принадлежат теме. Это модуль другого вида: `kind()` возвращает `CoreKind::Theme`, `provide` называет `adzercms/theme-implementation`, а имя модуля стоит в `THEME_MODULE`. За основу возьмите тему движка, [`packages/theme`](../../packages/theme).

На тему рассчитывают все модули, поэтому в новой должно быть всё, что есть в теме движка. [Проверка модуля](../module-development.ru.md#проверка-модуля) сравнивает их и перечисляет, чего не хватает:

- всех шаблонов, функций, фильтров и тестов Twig
- стилей для классов, которые встречаются в шаблонах установленных пакетов `adzercms/*`
- переменных с цветами и остальных переменных, которые эти пакеты берут без запасного значения
- класса с интерфейсом `AdzerCMS\Contracts\Ui\Palette`. Его метод `schemes()` перечисляет цвета, из которых владелец выбирает основной. Выбранный цвет тема получает в переменной `--brand`
