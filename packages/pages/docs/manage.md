# Working with the pages of the site

English | [Русский](manage.ru.md)

How to work with the pages of an AdzerCMS site after [the site is built](guide.md): changing pages, the look of blocks, blocks of your own, the view on a phone, addresses and documents. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Change a page

1. Sign in to the admin area and open the page on the site. A panel that only administrators see appears at the top. Click "Edit" and then "Builder".

   ![The panel above the header of the site, "Edit" is outlined](images/en/panel.png)

2. Make the changes and click "Save". Visitors see them at once.

- "Undo" takes back a change until the page is saved
- To move a block, use the arrows above it or drag it in the "Layers" list at the bottom left
- Only administrators see an unpublished page: choose it in "Site" and click "Open"

## Change the look of a block

Click a block, and "Design" opens on the right.

![A block with a background color of its own, the "Background color" field is outlined](images/en/style.png)

- "Background": a color, a gradient or a picture
- "Text": the font, the size, the color and the alignment
- "Spacing" and "Size": the room around the block and its height
- "Border and shadow": a line around the block, rounded corners and a shadow
- "Appearance on scroll": the block appears smoothly when a visitor scrolls to it
- "Pinning on scroll": the block stays at the top or the bottom of the screen, such as a strip with the "Book a class" button

The cross beside the name of a field returns the usual look.

## Make a block of your own

1. Drag "Free block" onto the page and drag texts, pictures, buttons and other elements into it.
2. Double-click a text to change it. Move an element with the mouse and change its size by the handles on its edges.
3. Select a button or a picture and type in "Link" where it leads.

![A free block with a text, a button and a picture, the link of the button is outlined](images/en/free.png)

- "Video" plays clips of VK Video and Rutube: paste a link to the clip
- "Gallery" shows several pictures one after another
- "Hint" is an icon that opens a text with a picture

To put a finished block on other pages, click "Save to my blocks" above it. The block appears on the left, in "My blocks".

## Check the page on a phone

Ready-made blocks fit a phone by themselves. Check free blocks:

1. Click the phone at the top of the builder.
2. Drag the elements to new places. To put an element under the others, select it and choose "In the flow" in "Place" → "Placement".

![The page at the width of a phone, the phone button and the "Placement" field are outlined](images/en/phone.png)

What you change at the width of a phone doesn't affect the computer. What you change at the width of a computer shows on all screens. To hide a block on a phone, choose "Hide" in "Visibility".

## Lead to a block by a link or open it in a window

1. Select the block and type a name in Latin letters in "Name for links", for example `rules`.
2. Type `#rules` as the address of a button on the same page. A click scrolls the page to the block.
3. If the block should open in a window above the page, check "Show as a window". The block leaves the page and opens only by the link.

![A block with the name rules in a frame of a window, "Name for links" and "Show as a window" are outlined](images/en/window.png)

A menu item leads to a block too: choose "Link" and type the address of the page with the name of the block, `/gift#rules`.

## Change the address of a page

Type a new address in the page settings and save. The old links keep working: the site takes visitors from the former address to the new one.

If you move from another site, type the addresses of its pages in "Former addresses" of the new pages, one per line, for example `/services.html`. Links from search engines and other sites will open the new pages.

## Put pages together with tabs

Give the pages addresses inside one: `/class`, `/class/kids` and `/class/adults`. Tabs with these pages appear under the title of each of them.

## Change the titles of module pages

The shop, the knowledge base and other modules write the titles and descriptions of their pages for search engines themselves. To type your own, open "Site" → "SEO", choose a page and fill in the fields. An empty field returns the text of the module.

## Show the date of a document

1. Type when the document comes into force in "Settings" → "General" → "Documents" → "Document editions" and save.
2. In the builder, select the text of the document, click the pencil above it and type `{{core.edition}}` as the first line. Leave an empty line below it.

A visitor sees "Edition in force since January 15, 2026" there. When you prepare a new edition, replace the text of the document and add two dates of the edition in the same place: when it is published and when it comes into force. Until it comes into force, a visitor sees that the text below is of the new edition and when it starts to apply. The editions are common to all documents of the site.

## Remove a page

- Uncheck "Published", and the page leaves the site and the menu. Its content stays in the admin area
- Check "Hide from search engines", and the page opens by a link and from the menu, but doesn't get into the search
- "Delete page" removes the page with its blocks for good
