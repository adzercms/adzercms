# Building a site

English | [Русский](guide.ru.md)

How to build a site on AdzerCMS: the home page, other pages, the menu, documents and search engines. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Install the modules

1. Open "Extensions" in the admin area, find "Site pages" and click "Install". If the site asks whether to go on with an unverified version, click "Yes".
2. Install "Page builder" the same way.

The installation starts within a minute, the "Operations" tab shows how it goes. After that "Site" appears in the menu of the admin area.

The name, the logo and the brand color of the site are set in "Settings" → "Branding".

## Build the home page

1. Open "Site" and click "+ Page". Type the title and the address `/`: the home page opens at this address. Click "Create".
2. Click "Builder". It has the blocks on the left, the page in the middle and the page settings on the right.
3. Drag the "Hero" block onto the page.

   ![The builder: blocks on the left, an empty page in the middle, page settings on the right, the "Hero" block is outlined](images/en/editor.png)

4. Type the title, the text and the button in the window that opens, choose a picture and click "Apply".

   ![The window of the "Hero" block with the title, the text, the picture and the button, "Apply" is outlined](images/en/block.png)

   In "Button address" type where the button leads: `/class` is a page of your site, `https://…` is another site.

5. To add another block, click "Add a block below" above the selected one. The window that opens shows what each block looks like.

   ![The selected block on the page, the "Add a block below" button above it is outlined](images/en/add.png)

6. Click "Page settings", check "Published" and click "Save".

   ![The builder with the finished page, "Published" and "Save" are outlined](images/en/publish.png)

The home page is ready:

![The home page of the site: a title, a button, a big picture and three cards](images/en/home.png)

To change a text, double-click it on the page. The pictures, buttons and links of a block are changed with the pencil above the block.

Ready-made blocks:

| Block | What it is for |
|---|---|
| "Hero" | The beginning of the page: a title, a text, a button and a big picture |
| "Text" | A description, an article or a document with headings, lists and links |
| "Advantages" | Short points in a row |
| "Cards" | Goods, services or works: a picture, a title, a text and a link |
| "Questions" | A visitor clicks a question to open the answer |
| "Call to action" | A title, a text and a button, for example at the end of the page |
| "Request form" | A visitor leaves a phone number or an email. Needs the ["Website leads"](../../leads/docs/guide.md) module |
| "Products" | Products of the shop with their prices. Needs the ["Online shop"](../../shop/docs/guide.md) module |
| "Contacts and requisites" | The phone, the address and the requisites of your company. Needs the "Organizations" module and the [requisites filled in](../../invoices/docs/guide.md) |

If none of them fits, [make a block of your own](manage.md#make-a-block-of-your-own).

## Add pages and the menu

1. Add the other pages in "Site" the same way, each with an address of its own, such as `/class` or `/contacts`.
2. Open "Site" → "Menu", click "+ Item", choose a page and click "Save".

The pages appear in the header of the site:

![The header of the site with the items Home and Pottery class](images/en/menu.png)

- Drag the items to change their order
- If the title of a page is long, type a short one in "Menu item label" in the page settings
- To put a link to another site in the menu, choose "Link" in the window of the item

## Add documents

A privacy policy, an offer and other documents are ordinary pages with the "Text" block.

1. Create a page with the address `/privacy` and drag the "Text" block onto it. Type any word in the "Text" field and click "Apply".
2. Double-click this word on the page, delete it and paste the document from Word or Google Docs. Headings, lists and tables stay as they were. The buttons at the top format the selected text.

   ![The text of a privacy policy on the page, the formatting buttons at the top are outlined](images/en/document.png)

3. Publish the page.
4. Type `/privacy` in "Settings" → "General" → "Documents" → "Privacy policy link" and save. The address of the offer goes to "Offer link".

The site puts the links to both documents under the registration form. The link to the policy also appears under the request form and in the cookie notice. Add the links to the site footer yourself, in "Settings" → "Branding" → "Site footer": `[Privacy policy](/privacy)`.

## Show the site to search engines

1. Fill in "Description for search engines" in the settings of each page: one or two sentences about what is on the page. A search engine shows them under the title of the page. "Link picture" is seen when somebody sends a link to the page in a messenger.
2. Type the name of the site with a dash, `— Clay House`, in "Settings" → "Branding" → "Ending of the site page titles". The title of a page in the search and on the browser tab becomes "Pottery class — Clay House".
3. When the site is ready, turn on "Search engine indexing" in "Settings" → "General". Until then the site asks search engines not to visit it.
4. Add the site to Google Search Console and Yandex Webmaster. The address of the sitemap is `https://example.com/sitemap.xml`. The site tells Bing and Yandex about new and changed pages itself.

The site is ready. How to change the look of blocks, check the site on a phone and change addresses is in ["Working with the pages of the site"](manage.md).

## If something doesn't work

- The address of the site opens the sign-in to the account area. There is no published page with the address `/`
- The shop or another section opens instead of your home page. Choose "The page at “/”" in "Settings" → "General" → "Home page of the site"
- A page answers with error 404. Check "Published" in its settings and save
- A page is not in the menu, and its row in "Site" → "Menu" has no mark in "Shown". The page isn't published
- The builder answers "The page changed after the editor opened". Somebody saved the page in another tab. Open the builder again and repeat your changes
