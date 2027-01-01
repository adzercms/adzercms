# Dates, prices, files and styles on the pages of a module

English | [Русский](page-elements.ru.md)

Instructions for dates, prices, files, states, styles and a map on a page of a module. You need to know PHP and Symfony and have the `Hours` module from [Pages in the admin panel and the customer account area](admin-and-account.md).

Done this way, the page speaks the language of the reader and keeps the look of the site, even when the owner picks another theme or a customer turns on the dark one.

Add the texts for the new keys to both translation files, as in [the first module](../module-development.md#write-the-texts), and run `vendor/bin/adzercms-check` at the end: it names the packages you need to add to `require` of the module.

## Dates

A reader in English sees 12/24/2026, a reader in Russian sees 24.12.2026. The `date` filter in Twig doesn't know about the language, so print dates with ready-made keys:

```twig
{{ 'core.moment.day'|trans({at: hours.dayOff}) }}
```

| Key | English | Russian |
|---|---|---|
| `core.moment.day` | 12/24/2026 | 24.12.2026 |
| `core.moment.time` | 1:33 PM | 13:33 |
| `core.moment.day_time` | 12/24/2026, 1:33 PM | 24.12.2026, 13:33 |
| `core.moment.day_month` | 12/24 | 24.12 |
| `core.moment.month` | December | декабрь |

If the date stands inside a phrase, describe it right in the text of the phrase, such as `We are closed on {day, date, ::MMMMd}`, and pass the date itself: `{{ 'hours.day_off.notice'|trans({day: hours.dayOff}) }}`. The letters after `::` list the parts of the date: `y` is the year, `MM` is the month as a number, `MMMM` is the month as a word, `d` is the day. The order of the parts and the punctuation depend on the language.

## Prices

The `money` filter adds the ruble sign and rounds to whole rubles, `precise` shows kopecks if there are any and takes the code of another currency:

```twig
{{ '1500.50'|money }}    {# ₽1,501, in Russian 1 501 ₽ #}
{{ '1500.50'|precise }}  {# ₽1,500.50, in Russian 1 500,50 ₽ #}
{{ '1500.00'|precise }}  {# ₽1,500, in Russian 1 500 ₽ #}
{{ '20.00'|precise('USD') }}  {# $20, in Russian 20 $ #}
```

Let's tell visitors the price of a visit on a day off. The text of the `hours.call` key is `A visit to you on a day off costs {price}`:

```twig
<p class="hours-call">{{ 'hours.call'|trans({price: 1500|money}) }}</p>
```

In PHP code, use `AdzerCMS\Core\Ui\Money`: `t('hours.call', ['price' => Money::rubles('1500')])`. `Money::precise()` does the same with kopecks. Keep prices as strings and calculate them with the methods of this class, `Money::add()` and `Money::multiply()`: a `float` loses kopecks on rounding.

## States

A state is easier to notice when it has a color. Add a method to `HoursSettings` and import `AdzerCMS\Contracts\Ui\Badge`:

```php
public function state(): Badge
{
    return null === $this->dayOff() ? Badge::good(t('hours.state.open')) : Badge::warn(t('hours.state.day_off'));
}
```

The `badge()` function draws the mark. Put it next to the heading of the page in `modules/hours/templates/admin/hours.html.twig`:

```twig
{% block heading %}{{ 'hours.title'|trans }} {{ badge(hours.state) }}{% endblock %}
```

- `Badge::good()`: green, everything is fine
- `Badge::warn()`: orange, needs attention
- `Badge::bad()`: red, an error
- `Badge::idle()`: gray, turned off or not important

If the states are cases of an enum, implement the `AdzerCMS\Contracts\Ui\Badged` interface in the enum, and pass a case to `badge()`.

## Buttons and windows

For common actions, take the ready-made texts of the site, then the same button is called the same everywhere: `core.action.save`, `core.action.edit`, `core.action.drop` for "Delete", `core.action.create`, `core.action.close`, `core.action.copy`, and `core.action.to_list` for the link from a record back to the list. If the action is special, such as "Announce a day off", write your own text.

- `<button>`: the main button. Add the `secondary` class for a button of less importance and the `danger` class for an action that can't be undone
- `<a class="button">`: a link that looks like a button
- On a page of the public site add the `button` class to `<button>` too: `<button class="button">`. A [site design](site-design.md) styles this class, and a button without it may stay unstyled
- `data-confirm="question"` on a form or a button asks the question before the form is sent
- `data-record="address"` opens the address in a window. How to make a window is described in [Draw the page and the window](admin-and-account.md#4-draw-the-page-and-the-window)

When an action is refused, tell the person what to do. `AdzerCMS\Contracts\Refusal` takes the reason and, if the person can fix it on another page, the route and the parameters of that page. Then the `reason()` macro from `@Theme/_refusal.html.twig` shows the reason as a link:

```php
return new Refusal(t('hours.refusal.empty'), DayOffController::PAGE);
```

## Files

To let the administrator attach a PDF notice about the holidays and visitors download it from the site, add a form to the `page` block of `modules/hours/templates/admin/hours.html.twig`:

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

Accept the file in the controller, `modules/hours/src/Controller/NoticeController.php`:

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

- `@Theme/_file.html.twig` draws a button in the language of the page and the names of the chosen files next to it. It takes `name` and `accept`, and also `id`, `multiple` for several files and `required`
- The file goes to the server as soon as the person chooses it, and the field shows the progress. You don't have to do anything for this: the controller gets the file from `$request->files` as usual. If the person sends the form before the file has loaded, the form goes to the server right after the file
- `accept` only helps to choose a file, the browser doesn't check anything. `Allowance` checks the size in megabytes and the extension on the server and returns a ready reason, such as "txt files are not accepted"
- Save files only in the directory from the `adzercms.files_dir` parameter. The other directories of the site are replaced by an update, and on a server the site can't write there
- Visitors can't open this directory by an address. That's why the file is given out by a controller, and you decide in it who may download the file

To change a file before it's sent, for example to make a photo smaller, listen to the `file:prepare` event in your script. In `event.detail.task`, put a function that gets the list of files and an `AbortSignal` and returns a promise with the new list. If the promise fails, the field shows the text of the error.

## Your own styles

Put the styles into `modules/hours/public/hours.css` and take colors from the variables of the theme:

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

Connect the file in the template of the page, `modules/hours/templates/page.html.twig`:

```twig
{% block styles %}{{ parent() }}<link rel="stylesheet" href="{{ asset('bundles/hours/hours.css') }}">{% endblock %}
```

The `asset()` function needs the `symfony/asset` package. Add `"symfony/asset": "7.4.*"` to `require` of the module and name it in [`composer-dependency-analyser.php`](../module-development.md#dependencies), because the check doesn't look into templates.

Every theme has these variables:

- `--bg`: the background of the page, `--surface`: the background of cards and windows
- `--text`: text, `--text-muted`: hints and captions, `--border`: borders
- `--primary`: the main color of the site for buttons and borders, `--on-primary`: text on this color, `--primary-text`: links and accented text on an ordinary background
- `--success`, `--warning`, `--error`: colors of states

Each variable already holds two colors, for the light and the dark theme, so you don't need separate styles for the dark one. Mix other shades from these variables with `color-mix()`, as in the example. Another theme may not have the other variables, so give them a fallback value: `var(--radius, 10px)`.

If the styles are needed on every page of the site, connect the file with a block in the [`HEAD`](admin-and-account.md#show-a-block-on-a-page-of-the-site) place.

## Photos

A ready-made gallery shows photos one at a time: visitors turn them with arrows, with dots or with a finger on a phone. Put two photos of the office into `modules/hours/public/` and add the gallery to the `content` block of a page:

```twig
<div class="hours-photos" data-gallery>
    {% embed '@Theme/_gallery.html.twig' with {slides: [{photo: 'front.jpg'}, {photo: 'hall.jpg'}]} only %}
        {% block slide %}<a href="{{ asset('bundles/hours/' ~ slide.photo) }}" data-zoom><img src="{{ asset('bundles/hours/' ~ slide.photo) }}" alt="{{ 'hours.photo'|trans }}" loading="lazy"></a>{% endblock %}
    {% endembed %}
</div>
```

Add the `hours.photo` key with the text `Our office` and the styles in `modules/hours/public/hours.css`:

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

- The outer tag needs the `data-gallery` attribute and a grid with two areas: `stage` for the photo and `marks` for the dots. To put the dots beside the photo, change the grid: `grid-template: "marks stage"`
- `slides` is a list of anything you like, one item per photo. The `slide` block draws an item. Add `label`, a text to translate, to an item, and a screen reader reads it on the button of the photo
- To show small pictures instead of the dots, draw them in the `mark` block and pass `marks`, the name of the class for your styles
- `data-zoom` on a link to a photo opens the photo over the whole window. It works without a gallery as well, and inside a gallery the visitor turns the enlarged photos too

## Scripts and content from other sites

Put your own script into `public/` and connect it the same way as the styles:

```twig
<script type="module" src="{{ asset('bundles/hours/hours.js') }}"></script>
```

The site forbids the browser to run scripts written right in a page and to load anything from other sites. If someone manages to insert their code into a page, it won't work. That's why `onclick="…"` doesn't work either, and a script inside a page needs a permission: `<script nonce="{{ script_nonce() }}">`.

Add a map with the way to the office to `modules/hours/templates/page.html.twig`:

```twig
<iframe class="hours-map" src="https://yandex.ru/map-widget/v1/?ll=37.6177%2C55.7558&amp;z=16" title="{{ 'hours.map'|trans }}"></iframe>
```

For now there is an empty space instead of the map, and the browser console says that the frame is blocked. Allow the address of the map in `modules/hours/src/MapSource.php`:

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

The condition allows the map only on the page of the opening hours, the other pages stay protected. Besides `FRAME`, there are these constants:

- `SCRIPT`, `STYLE`, `IMG`: scripts, styles and pictures from another site
- `CONNECT`: addresses your script sends requests to
- `FORM`: addresses a form is sent to, such as the page of a payment system
- `WORKER`: the address of a web worker
- `FRAME_ANCESTORS`: sites that may show your page inside a frame

## Data from an outside service

When a page asks another service each time it opens, the person waits, and if the service is down, the page doesn't open at all. Take the answer through `AdzerCMS\Core\Module\Snapshot`: the page shows the saved one at once, and the site asks the service again after the page is sent.

Let's show the administrator the public holidays of the year. The class `modules/hours/src/Holidays.php` gets them:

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

- The site asks the service again when the saved answer is older than 15 minutes. To change the time, pass the number of seconds as the fourth argument of `answer()`
- While nothing is saved, the page waits for the service, but no longer than 10 seconds
- A `Refusal` isn't saved: the next page asks again

Pass the holidays to the page in `DayOffController`:

```php
#[Route('', name: self::PAGE, methods: ['GET'])]
public function page(Request $request, Holidays $holidays): Response
{
    return $this->render('@Hours/admin/hours.html.twig', ['hours' => $this->settings, 'holidays' => $holidays->listed($request)]);
}
```

Show them in the `page` block of `modules/hours/templates/admin/hours.html.twig`:

```twig
{% include '@Hours/admin/_holidays.html.twig' %}
```

The template of the block is `modules/hours/templates/admin/_holidays.html.twig`:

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

`@Theme/_rescan.html.twig` draws the "Refresh" button. It requests the address of `route` with the `Snapshot::RESCAN` header, which makes `answer()` ask the service at once, and replaces the block whose `id` is in `target`. If the address has parameters, pass them in `params`.

The controller `modules/hours/src/Controller/Admin/HolidaysController.php` returns the block to the button:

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

When a page takes answers from several services, ask them side by side with `AdzerCMS\Core\Http\ConcurrentClient`. Here `$this->weather` is one more class like `Holidays`:

```php
[$holidays, $weather] = $this->client->ask([
    fn (): array|Refusal => $this->holidays->listed($request),
    fn (): array|Refusal => $this->weather->listed($request),
]);
```

While one function waits for its service, the others go on, and the 10 seconds are one term for all of them. Send the requests with the usual `HttpClientInterface`.
