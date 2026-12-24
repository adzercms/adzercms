# Starting customer support

English | [Русский](guide.ru.md)

How to start customer support on an AdzerCMS site: clients write to you from their account, and answers to frequent questions are in a knowledge base on the site. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Install the module

Open "Extensions" in the admin area, find "Customer support" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".

The installation starts within a minute, the "Operations" tab shows its progress. After it the menu of the admin area has "Tickets" and "Knowledge base", and the account of the client has "Tickets".

## Set up the departments

The client chooses a department for a question. At first there are two: "Technical support" and "Finance". Type your own in "Settings" → "Customer support" → "Departments, comma-separated". The first one is offered by default.

![The settings of the support, the departments are outlined](images/en/departments.png)

On the same page you can change the size and the types of the files that a client attaches. A file can be up to 10 MB.

## Write the first article

A client who finds the answer in the knowledge base doesn't write to you.

1. In "Knowledge base" press "+ Category", type a title and an address in lowercase letters, for example `classes`, and press "Create".
2. On the page of the category press "+ Article", type a title and an address, press "Create".
3. Type a short description and the text. The text takes [Markdown](https://www.markdownguide.org/basic-syntax/): an empty line starts a paragraph, `1.` starts a numbered list.
4. Check "Published" and press "Save".

   ![The page of the article, the text and the Published checkbox are outlined](images/en/article.png)

The header of the site gets "Knowledge base", anyone can read it without an account:

![The knowledge base on the site: a category with an article](images/en/contents.png)

While there are no published articles, the site has no "Knowledge base".

## Give clients an account

Only a client with an account can write to support. Add clients yourself in "Users" with the "+ User" button. On a site with the "Online shop" module clients can sign up themselves, turn on "Buyers register themselves" in its settings.

## Open a test ticket

1. In "Users" add a client with an email and a password.
2. Open the site in a private window of the browser, log in as this client, open "Tickets" and press "New ticket".

   ![The New ticket page: the department, the subject and the message](images/en/new-ticket.png)

3. Check the admin area: the menu shows the number of tickets awaiting an answer next to "Tickets", and every administrator gets a notice. If you expected a letter and there is none, set up the [mail server](../../../docs/installation.md#first-settings).

   ![The Tickets section with the new ticket, the number in the menu is outlined](images/en/tickets.png)

4. Open the ticket and press "Delete ticket", then delete the test client.

The support is ready. How to answer, close tickets and correct mistakes is in [Answering clients](manage.md).

## If something doesn't work

- The site has no "Knowledge base". Check "Published" at least in one article
- The client doesn't get letters about your answers. Check that the client has an email in "Users" and that the [mail server](../../../docs/installation.md#first-settings) is set up
- The morning list doesn't come, old tickets aren't closed. The [scheduler](../../../docs/maintenance.md#scheduler) doesn't run on the server. Pass this link to the person who set the site up
