# Taking requests from your site

English | [Русский](guide.ru.md)

How to put a request form on an AdzerCMS site: on a page, in the menu and behind any button. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Install the modules

1. Open "Extensions" in the admin area, find "Website leads" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".
2. If the menu of the admin area has no "Site", install "Site pages" the same way.

The installation starts within a minute, the "Operations" tab shows its progress. After it the menu of the admin area has "Leads".

## Put the form on a page

1. Open "Site" and choose a page. To make a new one, press "+ Page", type its title and address, for example `/class`, press "Create", check "Published" and save.
2. Press "+ Block" and choose "Request form".
3. Type a title and a text for the visitor. In "Topic" type what the request is about: you will see it in the list of leads. Press "Save".

   ![The New block window, the Request form block and the topic are outlined](images/en/block.png)

The form appears on the page:

![The page of the site with the title, the text and the request form](images/en/form.png)

## Put a button in the menu of the site

The button opens the same form in a window over any page.

1. Open "Site" → "Menu" and press "+ Item".
2. Choose "Link", type a label and the address `#lead`, press "Save".

   ![The New menu item window, the Link item and the #lead address are outlined](images/en/menu.png)

The address `#lead` works for the buttons of the blocks too: type it in "Button address" of "Hero" or "Call to action".

![The Leave a request window on the site with the name, the phone and the message](images/en/window.png)

A request from such a window comes without a topic.

## Set up the form

- Files. In "Settings" → "Website leads" fill in "Lead file size up to, MB", and the visitor can attach up to five files. While the field is empty, the form takes no files
- Data policy. Type its address in "Settings" → "General" → "Documents" → "Privacy policy link", and the line under the button leads to the policy

## Leave a test request

1. Fill in the form on the site and press "Send". A phone number or an email is required, one of them is enough. The form is replaced by "The request is sent".
2. Check the admin area: the menu shows the number of new leads next to "Leads", and every administrator gets a notice. If you expected a letter and there is none, set up the [mail server](../../../docs/installation.md#first-settings).

   ![The Leads section with the new lead, the number of new leads in the menu is outlined](images/en/leads.png)

3. Open the lead and delete it: "More" → "Delete lead".

The form is ready. How to handle requests, keep deadlines and take payment is in [Working with leads](manage.md).

## If something doesn't work

- There is no "Request form" among the blocks. Check in "Extensions" that "Website leads" is installed and on
- A new page doesn't open on the site. Check "Published" on it and save
- Robots fill in the form. Install one of the modules "Yandex SmartCaptcha", "Cloudflare Turnstile" or "hCaptcha" and enter its keys in "Settings", in the "Integrations" group
