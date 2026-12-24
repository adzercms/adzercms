# Give the site a design of its own

English | [Русский](site-design.ru.md)

This guide is for web designers and developers who know HTML, CSS and Twig. You will write a module that changes the look of the public site: the header, the footer, the fonts, the pages of other modules and the blocks the owner builds pages from. In the customer account area you will replace [the header](#keep-the-header-in-the-account-area). The rest of the account area and the admin panel keep their look, it's described [at the end](#change-the-look-of-the-admin-panel-too).

Some things need no module. The owner changes the name, the logo, the main color and the text of the footer in "Settings", "Branding", and builds pages from ready-made blocks in the "Site" section. If this is enough, stop here.

If you haven't written a single module yet, look through [the first module](../module-development.md#your-first-module): it explains how to create a module, add texts and run tests.

## Create the module

Create the `acme/coral` module from the template, as in [the first module](../module-development.md#1-create-a-module-from-the-template), and name it `Coral design`. The template creates a module that adds a feature to the site, so state in two places that this one is a design.

In `modules/coral/src/CoralBundle.php` change what `kind()` returns:

```php
public static function kind(): Kind
{
    return CoreKind::Design;
}
```

In `modules/coral/composer.json` add three packages to `require` and a section after it:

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

`1.0.0` is the version of the AdzerCMS interfaces, not of your module, so leave it as it is when you release new versions. You need `adzercms/pages` for [your own block](#add-a-block-of-your-own), and the templates use the other two. The check doesn't look into templates, so name `symfony/asset` in [`composer-dependency-analyser.php`](../module-development.md#dependencies).

Install the module with `composer require acme/coral:@dev` and turn it on in `.env`. A site has one design at a time, and its variable has a name of its own:

```dotenv
DESIGN_MODULE=Coral
```

To return to the usual look, leave the variable empty: `DESIGN_MODULE=`.

## Draw the header and the footer

Every page of the public site is drawn inside the `@Design/layout.html.twig` template. While your module doesn't have this file, the site takes the one of the theme. Create `modules/coral/templates/layout.html.twig`. It takes the page of the theme and replaces two parts of it:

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

- `@Theme/_brand.html.twig` shows the logo and the name of the site. Our header is dark in both color themes, so `scheme` asks for the logo made for the dark theme. If the background of your header changes with the theme, leave `scheme` out
- `site_menu()` returns the links of the menu in the order the owner has set in "Site", on the "Menu" tab. A link has `label`, `url`, `current` for the page that is open now, `external` for another site, `count`, such as the number of products in the cart, and `icon`. To draw the icon, write `{% import '@Theme/_icons.html.twig' as icon %}` and `{{ icon.glyph(link.icon) }}`
- `@Theme/_languages.html.twig` shows the links to the other languages when the site has several addresses in [`SITE_ZONES`](../installation.md#extra-settings). A link opens the same page on the address of that language, and a customer who has signed in stays signed in there. On a site with one address the template shows nothing. To put a globe before the name of the language, pass `glyph: true`
- `@Theme/_entry.html.twig` shows the "Log in" button to a visitor and the menu with the avatar to a customer. To draw them your own way, include the template with `embed` and replace its `login` and `account` blocks
- `brand.cabinetUrl` is filled in when customers sign in on another site of the company. Then the button leads there
- `brand.footer` is the text from the "Site footer" setting, `brand.years` is the current year or the years since the one the owner has set
- `<!--noindex-->` and `data-nosnippet` ask search engines not to show the menu and the footer in the text of search results

Draw the header only in the `header` block and the footer only in the `footer` block. The owner can mark a page "Without the site header" or "Without the site footer", and then the site drops the block.

## Choose fonts, colors and sizes

Put the styles into `modules/coral/public/coral.css`:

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

Open the site in [development mode](../module-development.md#3-start-the-site-in-development-mode). Every public page has got the coral header: the home page, the shop, the opening hours and even the "Page not found" page. You didn't change their templates, because each of them takes the header from the design.

The styles of a page follow a few variables, and the design sets them:

- Colors are in [the variables every theme has](page-elements.md#your-own-styles), such as `--surface` and `--text`. Give them other values on an element, as on `.coral-header`, and everything inside follows. `--primary` is the main color the owner picks in "Branding"
- `--font` is the font of the text, `--font-display` is the font of the headings. Use only these variables in your styles. When the owner picks another font for one block in the page builder, the builder changes both variables in this block
- `--pinned` is the height of a header that stays at the top while the page scrolls. The owner can pin a block to the top of the window, and the block stops under the header. If your header scrolls away, don't set the variable. Pin the header with `position: sticky`: when an administrator opens the site, a panel with links to the admin panel stands above the header, and a header with `position: fixed` covers it
- `--docked` is the height of a panel at the bottom of the window, such as a menu on a phone. Blocks pinned to the bottom stand above it

To use a font of your own, put its files into `modules/coral/public/` and describe it with `@font-face`. The browser doesn't load fonts from other sites: the site forbids it for safety.

Style buttons by the `button` class and less important ones by `button secondary`. Pages of all modules put these classes on links and on form buttons alike. A bare `button` tag is, for example, an arrow of a photo gallery, and a style for the tag breaks it.

## Keep the header in the account area

A customer opens the account area and sees the header of the theme there, without the menu of the site. To keep your header, create `modules/coral/templates/cabinet.html.twig`. It takes the page of the account area and replaces its header:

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

Add two lines to `modules/coral/public/coral.css`:

```css
.coral-cabinet { --font-display: Georgia, 'Times New Roman', serif; --pinned: 72px; }
.coral-cabinet .coral-header { top: var(--impersonate-height); color-scheme: dark; }
```

- The `label` with `for="sidebar-toggle"` is the menu button of a phone: it opens the sections of the account area. Without it a customer with a phone can't get to them. On a wide screen the button is hidden, and the sections stand on the left
- `@Theme/_theme.html.twig` is the button that switches between the light and the dark theme
- `block('header_side')` draws the avatar with its menu and what modules add to the header, such as the balance
- `--pinned` tells the sections where to stop when the page scrolls. If your header scrolls away, set `--pinned: 0px`
- `--impersonate-height` is the height of the strip an administrator sees at the top after signing in as a customer. The rest of the time it is zero
- `color-scheme: dark` makes the balance and the buttons in the header take their dark colors, so that they can be read on the coral background

Two more blocks are there if you need them: `nav_end` adds links of your own below the sections, `bottom` replaces the panel at the bottom of a phone.

The admin panel keeps the header of the theme. So does the account area when [`SITE_URI`](../installation.md#extra-settings) gives the site an address of its own.

## Change a page of another module

Suppose the owner has added the "Advantages" block to the home page. The `pages` module draws it as cards, and you want a numbered list. Copy the path of the original template, [`packages/pages/templates/blocks/advantages.html.twig`](../../packages/pages/templates/blocks/advantages.html.twig), into `templates/bundles/` of your module, after the name of the bundle. You get `modules/coral/templates/bundles/PagesBundle/blocks/advantages.html.twig`:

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

Add the styles of the list to `modules/coral/public/coral.css`:

```css
.coral-steps { max-width: 720px; margin: 0 auto; padding: 40px 24px; }
.coral-steps li::marker { color: #b93a26; font: 700 24px var(--font-display); }
```

Any template of any module changes the same way: a product card is `modules/coral/templates/bundles/ShopBundle/_cards.html.twig`, the "Page not found" page is `modules/coral/templates/bundles/ThemeBundle/error.html.twig`. If the site doesn't have this module, the file does no harm.

- To add something to the original and not to rewrite it, include it by a name with an exclamation mark: `{% include '@!Pages/blocks/advantages.html.twig' %}`
- After an update of the module compare your copy with the new original. The site keeps drawing yours, so a new field or a fix in the original doesn't reach the page by itself

A template of a block follows two more rules:

- Put `id="{{ id }}"` on the outer tag. By it the page builder finds the block to which the owner gives a background, a font or an indent
- Put `{{ field_mark(value) }}` on the tag that holds the text of one field and nothing else. In the page builder the owner clicks this text and changes it right on the page. Visitors get no extra code

## Add a block of your own

Suppose the design has a row of large figures, "14 kinds of bread, 3,400 loaves a day", and no ready-made block looks like it. Add your own, and the owner will enter the figures in the page builder. Create `modules/coral/src/Figures.php`:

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

- `key()` is the name under which the site stores the block. Start it with the name of your module: if two blocks have the same key, pages don't open. Don't change the key later, or the blocks already added disappear from the pages
- `label()`, `category()` and `icon()` tell where the owner finds the block: its name, its group (`Content`, `Contact` or `Offer`) and its icon from [`packages/theme/templates/_icons.html.twig`](../../packages/theme/templates/_icons.html.twig). To put the block before others in the group, add `#[AsTaggedItem(priority: 40)]` to the class: a block with a larger number comes first
- `fields()` lists what the owner fills in. The types are the same as in [the settings](data.md#add-settings-of-other-types), `Type::Photo` is a picture. The heading goes to the field named `self::TITLE`: if the block is the first on the page, the site makes its heading the main one
- `data()` returns what the template needs besides the fields, for example products from the database. In the template it's `data`
- `sources()` lists the classes of the records the block shows. When such a record changes, search engines learn that the page has changed
- `schema()` returns a description of the block for search engines by [schema.org](https://schema.org), and `null` if there is nothing to describe
- `check()` returns `Refusal` with a reason if the owner has entered a wrong value

The template is `modules/coral/templates/blocks/figures.html.twig`. The values of the fields are in `values`, and `level` is the level of the heading:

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

The `Equipped` interface with its `head()` method is for a block that has styles or a script of its own. The site adds them only to the pages with this block. Create `modules/coral/templates/blocks/_figures_head.html.twig`:

```twig
<link rel="stylesheet" href="{{ asset('bundles/coral/figures.css') }}">
```

And the styles, `modules/coral/public/figures.css`:

```css
.coral-figures { padding: 40px 24px; }
.coral-figures ul { display: flex; flex-wrap: wrap; justify-content: center; gap: 24px 64px; margin: 0; padding: 0; list-style: none; text-align: center; }
.coral-figures strong { display: block; color: var(--primary-text); font: 700 48px var(--font-display); }
```

[Add the texts](../module-development.md#6-write-the-texts): `coral.figures.name` is `Figures`, `coral.figures.title` is `Title`, `coral.figures.list` is `Figures`, `coral.figures.number` is `Number`, `coral.figures.caption` is `Caption`. In the admin panel open "Site", choose a page and add the "Figures" block to it. If the `builder` module is on, the block is also in the page builder, among the blocks of the "Content" group.

## Test it

Write a test that opens the home page with your block, `modules/coral/tests/CoralTest.php`:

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

[Tell the site about the tests](../module-development.md#9-write-a-test) and run `bin/phpunit --testsuite Coral`. Then look at the pages with your eyes: on a wide screen, on a phone, in the dark theme and with a long menu.

## Give a page a menu of its own

Suppose a page of your module describes one service, and the menu of the whole site only distracts from it. Hand the page other links in its controller, before `render()`:

```php
SiteNav::replace($request, [
    new SiteLink($translator->trans('hours.title'), $this->generateUrl(HoursController::PAGE)),
]);
```

The classes are `AdzerCMS\Core\Ui\SiteNav` and `AdzerCMS\Contracts\Ui\SiteLink`. `site_menu()` returns these links on this page, so the menu changes in any design. The other pages keep the menu of the site.

If the site doesn't have the `pages` module, nobody sets the order of the menu, and the links of modules stand by [their weight](../module-development.md#7-add-a-link-to-the-menu). To set another order, implement `AdzerCMS\Contracts\Ui\SiteMenu`. Its `arrange()` method gets the links of all modules and returns them in your order. The key of a link is the name of its route. If the link has parameters and an anchor, they follow the name: `shop_category?id=5#new`.

## Draw the page from scratch

Everything above takes the page of the theme with its styles and changes a part of it. If your design has nothing in common with the theme, write the whole page yourself. This is more work: the shop, the forms and other pages of modules expect the styles of the theme, and without them you style every page the site has.

For example, the whole layout of another design, `modules/mint/templates/layout.html.twig`:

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

Keep all the parts of this template, pages of other modules rely on them:

- The `title`, `styles`, `meta`, `header`, `page` and `footer` blocks. Pages fill them in: `page` with the contents, `styles` with their styles, `meta` with the tags for search engines
- `page_head().title` is the title the owner has given to the page in "Site", on the "SEO" tab, `brand.titleEnding` is the common ending of all titles from "Branding"
- `@Theme/_components.html.twig` connects the styles of the photo gallery, of the enlarged photo and of the hints. It goes before your styles so that you can change them
- `@Theme/_site_panel.html.twig` shows an administrator the panel with the "Edit" button of the open page and links to the sections of the admin panel. Visitors don't get it. The panel brings its own styles and script, so your design doesn't style it
- `fragments('head')` and `fragments('end')` are [the places](admin-and-account.md#show-a-block-on-a-page-of-the-site) where modules put an analytics counter or a cookie notice
- `@Theme/_toasts.html.twig` holds the messages about what the visitor has done, such as "Added to the cart". A script shows them

The script of the design is `modules/mint/public/mint.js`. The first two lines turn on photos and hints:

```js
import 'adzercms/photos';
import 'adzercms/tips';
import {showToasts} from 'adzercms/toasts';

showToasts();
```

Give the script a name in the file `modules/mint/importmap.php`, and `importmap('mint')` in the template connects it:

```php
<?php

return [
    'mint' => ['path' => 'bundles/mint/mint.js', 'entrypoint' => true],
];
```

The `importmap()` function needs the `symfony/asset-mapper` package: add it to `require` and to `composer-dependency-analyser.php` next to `symfony/asset`.

In your styles, set [the variables every theme has](page-elements.md#your-own-styles) and also `--font`, `--font-display`, `--radius`, `--radius-lg` and `--backdrop`, the color behind an enlarged photo. Blocks of other modules take colors and sizes from them.

## Change the look of the admin panel too

The admin panel, the account area and the styles of the public site by default belong to the theme. This is a module of another kind: `kind()` returns `CoreKind::Theme`, `provide` names `adzercms/theme-implementation`, and the name of the module goes to `THEME_MODULE`. Take the engine theme, [`packages/theme`](../../packages/theme), as a base.

All modules rely on the theme, so a new one must have everything the engine theme has. The [module check](../module-development.md#module-check) compares them and lists what is missing:

- all templates, Twig functions, filters and tests
- the styles for the classes that templates of the installed `adzercms/*` packages use
- the variables of colors and the other variables these packages use without a fallback value
- a class with the `AdzerCMS\Contracts\Ui\Palette` interface. Its `schemes()` method lists the colors the owner chooses the main color from. The theme gets the chosen color in the `--brand` variable
