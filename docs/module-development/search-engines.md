# Help search engines find the page

English | [Русский](search-engines.ru.md)

This guide is for module developers whose module has a page on the public site. You will let search engines index the page, give it a title and a description for search results, show its place on the site, and close the pages that must stay out of search.

The examples continue the `Hours` module from [Writing a module](../module-development.md) and use the short days from [Keep records in your own table](data.md#keep-records-in-your-own-table).

## Let search engines index the page

The site doesn't know which addresses of a module are pages for people and which are, for example, addresses of forms. So it closes all of them in `robots.txt` until the module names its pages. Create `modules/hours/src/HoursPages.php`:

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

The first argument is the name of the route, the second is the name of the page for the owner. `sources` lists the classes of the records the page shows: when the administrator changes a short day, search engines learn that the page has changed.

Now the site does the following:

- `robots.txt` doesn't close the page, and `sitemap.xml` has its address with the date of the last change
- the owner can give the page another title and description in "Site", on the "SEO" tab, if the `pages` module is on
- the owner can make it the home page: "Settings", "General", "Home page of the site". The page then opens at `/`, `path()` and `url()` return this address, and `/hours` leads to it

The owner turns the search on with the "Search engine indexing" switch in "Settings", "General". Until then the whole site is closed, so a new site doesn't get into search half-finished.

### Many pages of one kind

If each record has a page, such as an article or a product, return a `PageSet` instead of `Page`. It holds the name of the route and two functions: the first returns a list of `Page` for all published records, the second gets the parameters of the address and returns one `Page` or `null` if there is no such record. In each `Page` pass `parameters`, the values for the address. For an example look at the articles of the knowledge base: [`packages/support/src/Help/KnowledgePages.php`](../../packages/support/src/Help/KnowledgePages.php).

If a page has other addresses under it, such as pages of a list, name their routes in `routes`, and `robots.txt` won't close them either. They don't get into `sitemap.xml`.

## Give the page a title, a description and a place on the site

A search result shows the title of the page, its description and the path to it: "Company › Opening hours". Add a block to the template of the page, `modules/hours/templates/page.html.twig`:

```twig
{% block meta %}
    {% include '@Theme/_seo.html.twig' with {title: 'hours.title'|trans, description: 'hours.description'|trans} only %}
    {% include '@Theme/_schema.html.twig' with {schema: trail_schema(trail)} only %}
{% endblock %}
```

Add the `hours.description` key with the text `Opening hours of our offices`.

- `@Theme/_seo.html.twig` writes the title, the description and the main address of the page. Social networks and messengers take them for the preview of a link. If the owner has entered other texts on the "SEO" tab, the page gets the texts of the owner. When the site has several addresses in [`SITE_ZONES`](../installation.md#extra-settings), the template also names the same page on each of them, and a search engine shows people the page in their language
- Pass `title` as in the example and not as `block('title')`. The text of a block is already prepared for HTML, and `&` in it would turn into `&amp;` in the search results
- `card` is the address of a picture for the preview of the link. Without it the site takes a picture with the logo
- `@Theme/_schema.html.twig` writes the data for search engines by [schema.org](https://schema.org). To add your own, for example an event, put it into the same list: `{schema: [event, ...trail_schema(trail)]}`

The path to the page is made in the controller. Add `trail` to the variables of the template:

```php
'trail' => $breadcrumbs->trail([
    ['name' => $translator->trans('hours.title'), 'url' => $this->generateUrl(self::PAGE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)],
]),
```

`$breadcrumbs` is the `AdzerCMS\Core\Seo\Breadcrumbs` service, `$translator` is `Symfony\Contracts\Translation\TranslatorInterface`. Pass all the pages from the section down to the open page, and `trail()` puts the home page first. If the owner has made this page the home page, `trail_schema()` describes the site and the company instead of the path.

If the page is deeper than its section, show the path to the reader as well. Inside `embed` of `@Theme/_section.html.twig` add a block, and pass `trail` to `embed`:

```twig
{% block eyebrow %}{% include '@Theme/_crumbs.html.twig' with {trail: trail} only %}{% endblock %}
```

## Test it

Create `modules/hours/tests/HoursSearchTest.php`:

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

## Keep a page out of search

`robots.txt` closes addresses by their beginning. Suppose each branch of the company has a page, `/branches/5`, and the administrator sees its draft at `/branches/5/draft`. Both addresses begin with `/branches/`, so the file leaves both open, and the draft gets into search. Add a mark to the route of the draft:

```php
#[Route('/branches/{id}/draft', name: 'hours_branch_draft', defaults: [Unindexed::ROUTE => true], methods: ['GET'])]
```

The class is `AdzerCMS\Core\Seo\Unindexed`. The site adds the `X-Robots-Tag: noindex, nofollow` header to the answer, so the mark works for a PDF file too. If only some of the records must stay out of search, set the same mark in the controller: `$request->attributes->set(Unindexed::ROUTE, true)`.

Links in emails need more care. Suppose the link `/hours/cancel/3f9a…` cancels a visit, and whoever knows the address can do it without signing in. Mark such a route with `AdzerCMS\Core\Security\KeyedAddress`:

```php
#[Route('/hours/cancel/{key}', name: 'hours_cancel', defaults: [KeyedAddress::ROUTE => true], methods: ['GET', 'POST'])]
```

The page stays out of search, has no analytics counters, and the browser doesn't tell the next site its full address. Otherwise the key would get into the reports of the counter, and its employees could use it.
