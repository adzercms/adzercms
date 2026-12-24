# Помогите поисковикам найти страницу

[English](search-engines.md) | Русский

Это руководство для разработчиков, у чьего модуля есть страница на публичном сайте. Вы откроете её поисковикам, дадите ей заголовок и описание для результатов поиска, покажете её место на сайте и закроете страницы, которым в поиске не место.

Примеры продолжают модуль `Hours` из руководства [«Свой модуль»](../module-development.ru.md) и берут короткие дни из раздела [«Храните записи в своей таблице»](data.ru.md#храните-записи-в-своей-таблице).

## Откройте страницу поисковикам

Сайт не знает, какие адреса модуля — страницы для людей, а какие, например, принимают формы. Поэтому он закрывает их все в `robots.txt`, пока модуль не назовёт свои страницы. Создайте `modules/hours/src/HoursPages.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Contracts\Seo\Page;
use AdzerCMS\Contracts\Seo\Pages;

use function Symfony\Component\Translation\t;

final readonly class HoursPages implements Pages
{
    public function pages(): array
    {
        return [new Page(HoursController::PAGE, t('hours.title'), sources: [ShortDay::class])];
    }
}
```

Первый аргумент — имя маршрута, второй — название страницы для владельца. В `sources` перечислены классы записей, которые показывает страница: когда администратор изменит короткий день, поисковики узнают, что страница изменилась.

Теперь на сайте есть вот что:

- `robots.txt` не закрывает страницу, а в `sitemap.xml` есть её адрес с датой последнего изменения
- если включён модуль `pages`, владелец может дать странице другой заголовок и описание в разделе «Сайт», на вкладке «SEO»
- владелец может сделать её главной: «Настройки», «Общие», «Главная страница сайта». Тогда страница открывается по адресу `/`, `path()` и `url()` возвращают этот адрес, а `/hours` ведёт на него

Поиск владелец включает переключателем «Индексация поисковиками» в разделе «Настройки», «Общие». До этого закрыт весь сайт, поэтому недоделанный сайт в поиск не попадёт.

### Много страниц одного вида

Если страница есть у каждой записи, например у статьи или товара, верните вместо `Page` объект `PageSet`. В нём имя маршрута и две функции: первая возвращает список `Page` для всех опубликованных записей, вторая получает параметры адреса и возвращает один `Page` или `null`, если такой записи нет. В каждый `Page` передайте `parameters`, значения для адреса. Посмотрите, как это сделано для статей базы знаний: [`packages/support/src/Help/KnowledgePages.php`](../../packages/support/src/Help/KnowledgePages.php).

Если у страницы есть другие адреса, например страницы списка, назовите их маршруты в `routes`, и `robots.txt` их тоже не закроет. В `sitemap.xml` они не попадают.

## Дайте странице заголовок, описание и место на сайте

В результатах поиска видны заголовок страницы, её описание и путь к ней: «Компания › Часы работы». Добавьте блок в шаблон страницы `modules/hours/templates/page.html.twig`:

```twig
{% block meta %}
    {% include '@Theme/_seo.html.twig' with {title: 'hours.title'|trans, description: 'hours.description'|trans} only %}
    {% include '@Theme/_schema.html.twig' with {schema: trail_schema(trail)} only %}
{% endblock %}
```

Добавьте ключ `hours.description` с текстом `Часы работы наших офисов`.

- `@Theme/_seo.html.twig` записывает заголовок, описание и основной адрес страницы. Соцсети и мессенджеры берут их для превью ссылки. Если владелец ввёл на вкладке «SEO» другие тексты, страница получит тексты владельца. Если в [`SITE_ZONES`](../installation.ru.md#дополнительные-настройки) у сайта несколько адресов, шаблон назовёт и эту же страницу на каждом из них, и поисковик покажет людям страницу на их языке
- Передавайте `title` как в примере, а не через `block('title')`. Текст блока уже подготовлен для HTML, и `&` в нём превратится в результатах поиска в `&amp;`
- `card` — адрес картинки для превью ссылки. Без него сайт возьмёт картинку с логотипом
- `@Theme/_schema.html.twig` записывает данные для поисковиков по [schema.org](https://schema.org). Свои данные, например о мероприятии, добавьте в тот же список: `{schema: [event, ...trail_schema(trail)]}`

Путь к странице составляет контроллер. Добавьте `trail` в переменные шаблона:

```php
'trail' => $breadcrumbs->trail([
    ['name' => $translator->trans('hours.title'), 'url' => $this->generateUrl(self::PAGE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)],
]),
```

`$breadcrumbs` — служба `AdzerCMS\Core\Seo\Breadcrumbs`, `$translator` — `Symfony\Contracts\Translation\TranslatorInterface`. Передайте все страницы от раздела до открытой, а главную `trail()` поставит первой сам. Если владелец сделал эту страницу главной, `trail_schema()` вместо пути опишет сайт и компанию.

Если страница лежит глубже своего раздела, покажите путь и читателю. Добавьте блок внутрь `embed` шаблона `@Theme/_section.html.twig`, а в сам `embed` передайте `trail`:

```twig
{% block eyebrow %}{% include '@Theme/_crumbs.html.twig' with {trail: trail} only %}{% endblock %}
```

## Напишите тест

Создайте `modules/hours/tests/HoursSearchTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class HoursSearchTest extends SchemaTestCase
{
    use Configuration;

    public function testSearchEnginesFindThePage(): void
    {
        $this->configure([Indexing::NAME => '1']);

        $this->client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('<loc>http://localhost/hours</loc>', (string) $this->client->getResponse()->getContent());

        $page = $this->client->request('GET', '/hours');
        self::assertSame('Opening hours of our offices', $page->filter('meta[name="description"]')->attr('content'));
        self::assertStringContainsString('BreadcrumbList', $page->filter('script[type="application/ld+json"]')->text());
        self::assertCount(0, $page->filter('meta[name="robots"]'));
    }
}
```

## Не пускайте страницу в поиск

`robots.txt` закрывает адреса по их началу. Допустим, у каждого филиала есть страница `/branches/5`, а её черновик администратор смотрит по адресу `/branches/5/draft`. Оба адреса начинаются с `/branches/`, поэтому файл оставляет открытыми оба, и черновик попадёт в поиск. Поставьте отметку маршруту черновика:

```php
#[Route('/branches/{id}/draft', name: 'hours_branch_draft', defaults: [Unindexed::ROUTE => true], methods: ['GET'])]
```

Класс — `AdzerCMS\Core\Seo\Unindexed`. Сайт добавит к ответу заголовок `X-Robots-Tag: noindex, nofollow`, поэтому отметка работает и для файла PDF. Если закрыть нужно только некоторые записи, поставьте ту же отметку в контроллере: `$request->attributes->set(Unindexed::ROUTE, true)`.

Ссылки из писем требуют большей осторожности. Допустим, ссылка `/hours/cancel/3f9a…` отменяет визит, и сделать это без входа может любой, кто знает адрес. Отметьте такой маршрут через `AdzerCMS\Core\Security\KeyedAddress`:

```php
#[Route('/hours/cancel/{key}', name: 'hours_cancel', defaults: [KeyedAddress::ROUTE => true], methods: ['GET', 'POST'])]
```

Страница не попадёт в поиск, на ней не будет счётчиков посещений, а браузер не сообщит следующему сайту её полный адрес. Иначе ключ попал бы в отчёты счётчика, и им могли бы воспользоваться его сотрудники.
