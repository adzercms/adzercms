# Create PDF documents

English | [Русский](pdf.ru.md)

This guide is for module developers. You will make a page of the admin panel with a document that the administrator prints or downloads as a PDF file. Invoices, tickets, contracts and reports are made the same way.

The example continues the `Hours` module from [Writing a module](../module-development.md). Suppose the company hangs its opening hours on the door. When the administrator adds a short day on the site, the sheet changes too, and all that's left is to print it.

You write the document as a Twig template with HTML and CSS. A separate module, the converter, makes a PDF file of it. The site has one converter for all documents, and AdzerCMS offers `dompdf` for this.

## 1. Turn on the converter

`dompdf` needs the `gd` extension of PHP. Install the module on the site:

```sh
composer require adzercms/dompdf
```

Choose it in the `.env` file of the site:

```dotenv
PDF_MODULE=Dompdf
```

In `modules/hours/composer.json`, add two lines to `require`. The first one means "any converter": the owner of a site can take another one. The second one is a package the code below uses:

```json
"adzercms/pdf-implementation": "^1.0",
"symfony/translation-contracts": "^3.7"
```

Then run `composer update acme/hours`. If a site turns on your module without a converter, the build stops with the message `module "Hours" requires a module selected in PDF_MODULE`.

## 2. Write the document

Create `modules/hours/templates/sheet.html.twig`:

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

`@Core/document/page.html.twig` is an empty A4 sheet with margins of 12 mm. It isn't connected with the theme of the site, so write all the styles of the document in the `styles` block. The `doc` class sets the font, its size and the black text on white. `brand.title` is the name of the site from the settings.

## 3. Show the document and give out the file

Create `modules/hours/src/Controller/Admin/SheetController.php`:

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

- `file()` receives the template and its variables and returns the content of the PDF file
- `PdfDocuments::response()` sends the file to the browser under the name you give. The name can be in any language. The browser opens the file in a tab. To make it save the file at once, pass `HeaderUtils::DISPOSITION_ATTACHMENT` of Symfony as the third argument

The page that shows the document is `modules/hours/templates/admin/sheet.html.twig`:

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

The document stands in an `iframe`, so the styles of the admin panel don't change it. `data-fit` makes the `iframe` as high as the document. The button with `data-print="#sheet"` prints only the document, without the menu and the buttons.

Add a link to this page to the `actions` block of `modules/hours/templates/admin/hours.html.twig`:

```twig
<a class="button secondary" href="{{ path('hours_admin_sheet') }}">{{ 'hours.sheet.title'|trans }}</a>
```

The texts:

| Key | Text |
|---|---|
| `hours.sheet.title` | Sheet for the door |
| `hours.sheet.print` | Print |
| `hours.sheet.download` | Download PDF |

## 4. Try it

1. In the admin panel open "Opening hours" and press "Sheet for the door". The page shows the name of the site, the opening hours and the short days.
2. Press "Print". The print window of the browser opens with this sheet.
3. Press "Download PDF". The browser opens the file `Opening hours.pdf`.

Test the same with `modules/hours/tests/SheetTest.php`:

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

The text inside a PDF file is compressed, so the test looks for the opening hours on the page and only checks that the file is a PDF.

## Add a logo, a QR code or a photo

The converter doesn't download pictures: instead of `<img src="https://…">` the file gets the text from `alt`. Put the picture itself into `src`, as a `data:` address. The core makes such addresses.

Suppose the sheet needs the logo of the company and a QR code that opens the page with the opening hours. The logo is already in the settings, on the "Branding" page. Add it to `modules/hours/templates/sheet.html.twig` above the heading, and the QR code below the table:

```twig
{% if brand.paperLogo %}<img class="logo" src="{{ brand.paperLogo }}" alt="">{% endif %}
```

```twig
<img class="qr" src="{{ qr }}" alt="">
```

Set the size of pictures in millimeters in the `styles` block, then they are the same on paper and in the file:

```css
.logo { max-width: 60mm; max-height: 20mm; }
.qr { width: 30mm; height: 30mm; margin-top: 8mm; }
```

The controller makes the QR code. Add one more parameter to its constructor and one more line to `data()`:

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

Other pictures:

- a file from `modules/hours/public/`, for example a stamp: `asset_data('bundles/hours/stamp.png')` in the template
- a photo from a setting of the [`Type::Photo`](data.md#add-settings-of-other-types) type: `AdzerCMS\Core\Setting\Images::dataUri($field)`
- a photo your module has saved with `AdzerCMS\Core\Photo\Photos`: `dataUri($place, $name)` of the same class

## Change the sheet

These rules go to the `styles` block of the document:

- Another size of the sheet: `@page { size: A5; }` or `@page { size: A4 landscape; }`
- Columns: use a table. Dompdf doesn't know flexbox and grid and puts such blocks one under another. If you can't do without them, connect [another converter](services.md#create-pdf-files-another-way)
- A new sheet before a block: `page-break-before: always`
- A table that takes several sheets: put its headings in `<thead>`, and each sheet starts with them

### Number the sheets

Put the footer before the block with the document, right inside the `body` block, otherwise only the first sheet gets it:

```twig
<div class="doc footer">{{ brand.title }}, <span class="number"></span></div>
```

```css
@page { margin-bottom: 20mm; }
.footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; }
.number::before { content: counter(page); }
@media print { .footer { display: none; } }
```

The footer stands in the bottom margin, so the margin is larger here. In the admin panel the document is shown without margins, and the footer isn't visible. The last line hides the footer when the administrator presses "Print": Chrome writes 0 instead of the number. In the PDF file the footer stays, because Dompdf skips the `@media print` rules. Dompdf doesn't know how many sheets there are in total, so "1 of 5" won't work.

### Use the font of the company

The browser shows the document in Arial, and Dompdf takes DejaVu Sans. Its letters are wider, so check the layout in the PDF file. DejaVu Sans has no emoji: they come out as empty squares.

To set the headings in the font of the company, put its TTF file into `modules/hours/public/`:

```css
@font-face {
    font-family: Brand;
    src: url("{{ asset('bundles/hours/brand.ttf') }}") format("truetype"), url("{{ asset_data('bundles/hours/brand.ttf') }}") format("truetype");
}
h1 { font-family: Brand; font-weight: normal; }
```

The browser takes the first address, and the converter takes the second one. Bold text needs a file of its own, that's why the heading has `font-weight: normal`.

### Fit the document to a phone

On a phone the document is as wide as the screen. If it doesn't fit, change it for narrow screens:

```css
@media screen and (max-width: 600px) { .hours { font-size: 16px; } }
```

Dompdf applies this rule too if the sheet without its margins is narrower than 600 pixels. An A4 sheet is 703 pixels wide, and the rule doesn't touch it. An A5 sheet is 468 pixels wide, so write `400px` in the rule for it.

## Send the document by email

Suppose the company has several offices, and the administrator of each one hangs the sheet on their own door. Add a "Send to administrators" button. First [name the event](notifications.md#1-name-the-event) in `HoursEvent`:

```php
case Sheet = 'hours.event.sheet';
```

```php
self::Sheet => '@Hours/notice/sheet',
```

The email is `modules/hours/templates/notice/sheet.html.twig`. The template for SMS and messengers isn't needed, they don't take files:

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

Then add a method to `SheetController`:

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

It uses these classes:

```php
use Acme\Hours\HoursEvent;
use AdzerCMS\Core\Notice\Attachment;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Language;

use function Symfony\Component\Translation\t;
```

A document is written in the language of the person who has opened the page. Here one administrator presses the button and others get the email, so the document is made inside `Language::speak()`: it switches the site to the language of the recipient and then back.

The button goes to the `actions` block of `modules/hours/templates/admin/sheet.html.twig`:

```twig
<form method="post" action="{{ path('hours_admin_sheet_mail') }}">
    {{ csrf_field() }}
    <button type="submit" class="secondary">{{ 'hours.sheet.mail'|trans }}</button>
</form>
```

| Key | Text |
|---|---|
| `hours.event.sheet` | New opening hours sheet |
| `hours.sheet.attached` | The sheet with the opening hours is attached. Print it and hang it on the door. |
| `hours.sheet.mail` | Send to administrators |
| `hours.sheet.sent` | The sheet is sent |

## Give each customer their own document

A customer opens a ticket or an invoice at an address with its number, such as `/cabinet/tickets/15.pdf`. Compare the owner of the record with the user who has opened the page, and throw `createNotFoundException()` for anyone else. Otherwise a customer changes 15 to 16 and reads the document of another person.

A document that has been given out must not change. Suppose an invoice was issued in March, and in April the company moved. If the template takes the address from the settings, the March invoice comes out with the new address. When you issue a document, save everything that's printed in it in the record. The [invoice of the `invoices` module](../../packages/invoices/src/Entity/Invoice.php) keeps the details of both sides this way.

## If the module can work without PDF

The opening hours are useful without a printed sheet too. If you don't want to make every site install a converter, remove `adzercms/pdf-implementation` from `require`, add `adzercms/dompdf` to `suggest` and hide the link when there is no converter. In `modules/hours/src/Controller/Admin/DayOffController.php`, find out whether the site has one:

```php
public function page(PdfDocuments $documents): Response
{
    return $this->render('@Hours/admin/hours.html.twig', ['hours' => $this->settings, 'sheet' => $documents->available()]);
}
```

And put the link in a condition:

```twig
{% if sheet %}
    <a class="button secondary" href="{{ path('hours_admin_sheet') }}">{{ 'hours.sheet.title'|trans }}</a>
{% endif %}
```

Without a converter `file()` stops with an error, so do the same everywhere you offer a document. The tests need the converter anyway: add `adzercms/dompdf` to `require-dev` of the module and run `composer require --dev adzercms/dompdf` on a site that doesn't have it.
