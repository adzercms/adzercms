# Pages in the admin panel and the customer account area

English | [Русский](admin-and-account.ru.md)

Instructions for adding pages of a module to the admin panel and the customer account area, and its data to ready-made pages: the dashboard, the list of users, the home page of the customer. You need to know PHP and Symfony and have the `Hours` module from [Writing a module](../module-development.md).

The example is a day off: the administrator announces it with a button, visitors and customers see the notice on the site.

## Add a page to the admin panel

### 1. Store the day off

Replace `modules/hours/src/HoursSettings.php`:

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

- `close()` saves the day off, `open()` cancels it. `Settings::save()` and `Settings::clear()` only prepare the change, `flush()` writes it to the database
- `Refusal` is an answer with the reason why the day can't be saved. In a moment you'll show this reason to the administrator
- When the day has passed, `dayOff()` returns `null`, and the notice disappears from the site by itself

### 2. Show the day off to visitors

The site, the admin panel and the account area will show the same thing, so put it into a template of its own, `modules/hours/templates/_hours.html.twig`:

```twig
{% if hours.dayOff %}<p class="flash">{{ 'hours.day_off.notice'|trans({day: hours.dayOff}) }}</p>{% endif %}
<ul>
    {% for line in hours.lines %}<li>{{ line }}</li>{% endfor %}
</ul>
```

In `modules/hours/templates/page.html.twig`, replace the list from `<ul>` to `</ul>` with this template:

```twig
{% include '@Hours/_hours.html.twig' %}
```

### 3. Write the controller

Create `modules/hours/src/Controller/Admin/DayOffController.php`:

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

- `#[IsGranted(Role::ADMIN)]` lets in only administrators. An address that starts with `/admin` protects nothing by itself: without the attribute any visitor can open the page
- `page()` shows the page, `dayOff()` shows a window with a form and accepts the form, `open()` cancels the day off
- `Fragment::go()` closes the window and opens the page. A usual redirect doesn't do that: the page would open inside the window
- `addFlash()` shows a message in the corner of the next page. Its kinds are `success`, `warning` and `error`

### 4. Draw the page and the window

The template of the page is `modules/hours/templates/admin/hours.html.twig`:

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

The template of the window is `modules/hours/templates/admin/_day_off.html.twig`:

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

- `@Theme/panel.html.twig` draws the header, the menu and the heading. The `actions` block is the place for buttons to the right of the heading
- `data-record` opens the given address in a window over the page. The template of a window holds only the contents, without the header and the menu of the site
- `hx-post` with `hx-target="#record"` sends the form and shows the answer in the same window. If the administrator picks a day that has passed, the window stays open and shows the reason
- `data-confirm` asks the question before the form is sent
- `csrf_field()` is required in every form with the `POST` method, otherwise the site answers with error 403

### 5. Add the page to the menu

Create `modules/hours/src/HoursItems.php`:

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

The site calls `items()` twice: for the menu of the admin panel, `Area::Admin`, and for the menu of the customer account area, `Area::Cabinet`. An administrator sees both menus.

### 6. Add the texts

Add these keys to both translation files, the same way as in [the first module](../module-development.md#write-the-texts):

| Key | Text |
|---|---|
| `hours.setting.day_off` | Day off |
| `hours.day_off.announce` | Announce a day off |
| `hours.day_off.cancel` | Cancel the day off |
| `hours.day_off.confirm` | Cancel the day off? |
| `hours.day_off.notice` | We are closed on {day, date, ::MMMMd} |
| `hours.day_off.past` | This day has already passed |
| `hours.day_off.saved` | The day off is announced |
| `hours.day_off.cancelled` | The day off is cancelled |

The `{day, date, ::MMMMd}` part turns into a date in the language of the reader: "December 31" or «31 декабря».

### 7. Try it

Open "Opening hours" in the menu of the admin panel and click "Announce a day off". First pick yesterday: the window shows "This day has already passed". Then pick a day in the future. The window closes, and the notice about the day off appears both here and on the page at `http://127.0.0.1:8080/hours`.

The "Settings" button next to yours comes from the site: it leads to the settings of your module.

The code uses three more packages, add them to `require` in `modules/hours/composer.json` and run `composer update acme/hours`:

```json
"doctrine/orm": "^3.7",
"symfony/clock": "7.4.*",
"symfony/security-http": "7.4.*",
```

### 8. Test it

Create `modules/hours/tests/DayOffTest.php`:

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

`admin()` creates an administrator and signs in, `post()` sends a form together with the hidden field from `csrf_field()`. `mockTime()` sets the date for the test, so the test passes in any year.

## Add a page to the customer account area

A page for a customer differs from a page for an administrator in the role and in the menu. Create `modules/hours/src/Controller/CabinetController.php`:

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

`Role::USER` lets in everyone who has signed in. A visitor who hasn't signed in gets to the login page.

The template is `modules/hours/templates/cabinet/hours.html.twig`:

```twig
{% extends '@Theme/panel.html.twig' %}

{% block title %}{{ 'hours.title'|trans }}{% endblock %}

{% block page %}{% include '@Hours/_hours.html.twig' %}{% endblock %}
```

In `HoursItems`, return an item for `Area::Cabinet` instead of the empty list:

```php
Area::Cabinet => [new MenuItem(CabinetController::PAGE, t('hours.title'), 650, icon: 'pin', bar: true)],
```

If the page shows something personal, such as orders or files, take the customer from the `#[CurrentUser] User $user` argument of the controller method and load only the records of this customer. When a customer opens the address of someone else's record, answer with `createNotFoundException()`.

## Set up a menu item

`MenuItem` takes these arguments. Only the first three are required:

- `route`: the name of the route the item opens
- `label`: the text of the item
- `weight`: the place in the menu, an item with a smaller weight comes first. In the admin panel "Dashboard" has the weight 0, "Users" 50, "Extensions" 910, "Settings" 990. In the account area "Home" has 0, "Profile" 950
- `routes`: beginnings of route names. While a page with such a name is open, the item stays highlighted. For example, with `['hours_admin']` the item is highlighted on all pages whose route names begin with `hours_admin`
- `group`: a group of your own, for the pages inside a service of your module. Items with the same name of the group stand together above the others and are separated by a line. Administrators see the name on the line, screen readers announce it to everyone. Without it the item goes to "Admin panel" or to "Account", like the items of all other modules
- `section`: a section of the admin panel from [`AdminSection`](../../packages/contracts/src/Ui/AdminSection.php) whose tab the page becomes, such as `AdminSection::Nodes`. The item leaves the menu: its page opens from the tabs under the heading of the section, and its number is added to the number of the section. If the module of the section isn't installed, the item stays in the menu. A page whose address has parameters, such as the page of a record, is shown without these tabs. A page has one row of tabs, so leave a page with tabs of its own in the menu
- `tab`: the text of the tab in the section when it differs from the text of the item
- `count`: a number next to the text, such as the number of new requests. The site doesn't show zero
- `dialog`: `true` opens the address in a window and not as a page
- `icon`: an icon. Give one to every item: when a person collapses the side menu, only the icons stay in it, and the text of the item becomes a hint. The names of the icons are in [`packages/theme/templates/_icons.html.twig`](../../packages/theme/templates/_icons.html.twig)
- `bar`: `true` puts the item into the bar at the bottom of the screen that the customer sees on a phone. The bar appears when there are at least two such items
- `value`: a text at the end of the item, such as the balance of the customer
- `parameters` and `fragment`: parameters of the route and an anchor on the page. They work only in the menu of the public site

The administrator gives an item another icon and another name in "Settings", "Menu". If your module returns some items only to some people, such as the owners of a service, this page doesn't show them to an administrator without the service. Implement [`AdzerCMS\Contracts\Ui\MenuCatalog`](../../packages/contracts/src/Ui/MenuCatalog.php) too and return all the items from `catalog()`: only this page calls it, the menu of a person holds the items of `items()`.

The menu of the public site takes the same `MenuItem`, but from a class with the `SiteSections` interface, such as `HoursLink` from the first module. It shows the icon and the number too, and doesn't use `group`, `section`, `dialog`, `value` and `bar`. With `parameters` and `fragment` a module gives several links to different parts of one page.

## Add a tab to a page of the site

To show the opening hours right on the dashboard, create `modules/hours/src/HoursTab.php`:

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

- `page()` returns the page that gets the tab:
  - `ADMIN_DASHBOARD`: "Dashboard" in the admin panel
  - `ADMIN_USER`: the page of a user in the admin panel
  - `ADMIN_REFERENCES`: "References" in the admin panel
  - `CABINET_HOME`: the home page of the customer. If there is only one tab, the customer sees its contents without the row of tabs
- `tabs()` lists the tabs: a key, a text, a weight and, if you need it, a number next to the text. The site calls this method each time the page opens, so don't load the contents of the tab here. Start the key with the name of the module: two tabs with the same key break the page
- `tab()` returns the template of the tab that is open and the variables for it. On `CABINET_HOME` it can also return `actions`, the buttons next to the heading, such as `[['href' => '/hours/new', 'label' => t('hours.add')]]`
- `routes` of a tab of `CABINET_HOME` lists the beginnings of the names of the routes that its rows open: on these pages the item of the home page stays highlighted in the menu. A section with tabs or settings of its own takes an item of the menu, not a tab
- `$subject` is the ID of the user. On `ADMIN_USER` it's the user whose page is open, on `CABINET_HOME` it's the customer. On the other pages it's `null`
- `$sticky` holds the parameters of the address that keep your tab open. If the tab has links that sort or page a list, add `$sticky` to their parameters, otherwise such a link opens the first tab. The name of the route for these links is returned by `AdminEntry::Dashboard->route()`, on the page of a user by `AdminEntry::User->route()`

## Show a block on a page of the site

To let the customer know about the day off right after signing in, show the notice on the home page of the account area. Create `modules/hours/src/DayOffNotice.php`:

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

The template is `modules/hours/templates/_day_off_notice.html.twig`:

```twig
<p class="flash">{{ 'hours.day_off.notice'|trans({day: day}) }}</p>
```

When there is nothing to show, return `null` from `fragment()`. The `$subject` argument is the ID of the user whose page is open, or `null` if the page doesn't belong to a user.

`place()` returns the place of the block. In the customer account area:

- `CABINET_LANDING`: the top of the page the customer sees right after signing in, for notices that mustn't be missed
- `CABINET_HOME`: the top of the home page
- `CABINET_PROFILE`: "Profile", the "Contacts" tab, under the contacts
- `CABINET_REGISTER`: above the registration form

In the admin panel:

- `ADMIN_DASHBOARD`: a tile with a number at the top of "Dashboard", `<div class="stat-card"><span class="stat-value">12</span><span class="stat-label">Requests</span></div>`
- `ADMIN_DASHBOARD_ACTIONS`: buttons next to the heading of "Dashboard"
- `ADMIN_USER`: a line in the "Information" section on the page of a user, `<div class="info-item"><span class="info-label">Contract</span><span class="info-value">No. 15</span></div>`
- `ADMIN_SETTINGS_MODULE.'hours'`: under the settings of the module, `hours` is the name of the module in lowercase. If the module has no settings, its page appears in "Settings" because of this block
- `ADMIN_SETTINGS.'mail'`: under the common settings. The names of these pages are in [`AdzerCMS\Contracts\Setting\Page`](../../packages/contracts/src/Setting/Page.php)

On several pages at once:

- `HEADER`: the header of the admin panel and of the account area, before the bell and the login
- `TOP`: replaces the header and the side menu when the owner of the site has chosen the menu "On top" in the branding settings
- `SITE_HERO`: the "Hero" block on pages of the public site, if the `Pages` module is on
- `HEAD`: inside `<head>` of every page of the site, for styles, scripts and meta tags
- `END`: the end of every page of the site, for windows that open over any page

Other modules have places of their own. For example, the shop lets you add a block to [the page of a product, the cart or an order](../../packages/shop/docs/extending.md#pages).

## Open the account area on your page

By default, the customer lands on the home page of the account area after signing in. To open a page of your module instead, implement [`AdzerCMS\Contracts\Ui\Landing`](../../packages/contracts/src/Ui/Landing.php):

- `leads()` tells whether the module opens the account area at all. If it returns `true`, the "Home" item moves to the "Account" group of the menu
- `landing()` takes the ID of the customer and returns the route of the page and its parameters. Return `null` to open the home page
- `group()` takes the ID of the customer and returns the group of the menu with the sections of your module. Other modules put their items next to your sections: for example, "Domains" goes after "Sites" of the hosting. Return `null` if the customer has no such sections

Show the blocks of `CABINET_LANDING` at the top of your page: `{% for part in fragments('cabinet.landing', app.user.id) %}{% include part.template with part.context only %}{% endfor %}`.

## Add the "Edit" button to a page of the site

An administrator who opens the public site sees a panel above it: links to the sections of the admin panel and, on a page made from a record, the "Edit" button. On the page of a product the button opens this product in the admin panel. To take the administrator from the page with the opening hours straight to the hours in the admin panel, create `modules/hours/src/HoursEditor.php`:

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

Open `/hours` as an administrator: "Edit" is the first button of the panel.

The site calls `address()` on every public page an administrator opens. `$route` is the name of the route of this page, `$parameters` are the parameters from its address, such as `id`. Return the address of the page in the admin panel, and `null` for the pages of other modules and for a page with nothing to edit.

## Add a column to the list of users

To show in the list of users who hasn't signed in for a long time, create `modules/hours/src/LastLogin.php`:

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

Add the `hours.last_login` key with the text "Last login" to the translation files and `"symfony/translation-contracts": "^3.7"` to `require` of the module.

- `columns()` lists the columns. The function in `Column` returns a DQL query with the value of the column for one user, and the site sorts the list by it when the administrator clicks the heading. If the values aren't in the database, return a list of the IDs of users instead, from the least value to the greatest: users out of the list count as the least. The site calls the function only when it sorts by this column. To hide the column on narrow screens, pass `secondary: true`
- `cells()` gets the IDs of all users on the page at once and returns the cells. Load the data for all of them with one query
- `search()` gets the text from the search field and returns the IDs of the users you've found by it, for example by the number of a contract. The site adds them to its own results
- `Cell` holds the text of a cell. A positive `sign` makes it green, a negative one makes it red, `strong` makes it bold, `note` adds a note in brackets, and `warning` adds an icon with an explanation

## Add an item to the menu of a user

The "⋯" button in the list of users opens a menu with actions on the user. To take the administrator from there to a tab your module adds to the page of a user, implement [`AdzerCMS\Contracts\Ui\RecordMenu`](../../packages/contracts/src/Ui/RecordMenu.php) in the class of the tab:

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

- `RecordGroup::Record` puts the item next to "Edit", `RecordGroup::Related` puts it next to "Log in as the user"
- `300` is the weight: items with a smaller one stand higher
- The last two arguments are the route and its parameters. The site adds the ID of the user as `id`
- `items()` doesn't know whose menu it is, so the items are the same for all users

## Link to pages of the admin panel and the account area

The owner of a site can replace both the admin panel and the account area with other modules, and then the names of their routes change. That's why a module doesn't write these names itself, and `vendor/bin/adzercms-check` reports an error if it finds one. In a template, use the `admin()` and `cabinet()` functions:

```twig
{% set profile = cabinet('profile') %}
{% if profile %}<a href="{{ profile }}">{{ 'hours.profile'|trans }}</a>{% endif %}
```

If the site has no account area, the function returns `null`, so check the address before you show the link.

In PHP code, `AdzerCMS\Core\Ui\Entries` does the same:

```php
$this->entries->url(AdminEntry::User, ['id' => $user->getId()]);
```

For a link in an email, pass `absolute: true`, and the address will include the domain.

- Pages of the admin panel are in [`AdminEntry`](../../packages/contracts/src/Ui/AdminEntry.php): `dashboard`, `users`, `modules`, `references`, `user` with the `id` parameter and `module_settings` with the `key` parameter, the name of the module in lowercase
- Pages of the account area are in [`CabinetEntry`](../../packages/contracts/src/Ui/CabinetEntry.php): `home`, `profile`, `contacts`, `security`, `login`, `register` and others

Links to pages of your own module need nothing special, use `path()` and `generateUrl()` as in any Symfony application.
