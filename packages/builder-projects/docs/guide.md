# A site builder for your clients

English | [Русский](guide.ru.md)

How to let the clients of your AdzerCMS site build sites of their own in their account area. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

A client puts a site together from ready blocks and shows it by a link. The site opens at an address of your site, with your name and logo in the header. To give it a domain and a header of its own, [move it to a separate AdzerCMS site](#move-the-site-to-the-domain-of-the-client).

## Install the module

1. Open "Extensions" in the admin area, find "Page builder projects" and click "Install". If the site asks whether to go on with an unverified version, click "Yes". "Site pages" and "Page builder" are installed together with it.
2. Turn on "Users sign up themselves" in "Settings" → "General". Without it visitors can't create an account, and you add clients yourself: "Users" → "+ User".
3. Check that [mail is set up](../../../docs/installation.md#first-settings) in "Settings" → "Mail and notices". The site emails clients the sign-up link and your decisions about their sites.

After that:

- "Projects" appears in the account area of every user, here the client builds sites
- "Builder" appears in the menu of the site: a page with the "Create a site" button and templates
- "Templates" appears in the admin area: the sites that clients have submitted for approval

## Build a site

Go the way of a client yourself: administrators have "Projects" too, in the menu on the left.

1. Open "Projects", click "New project", type the name and click "Create". The builder of the home page opens.
2. Drag blocks onto the page, fill them in and click "Save". Working with blocks is described in [Building a site](../../pages/docs/guide.md#build-the-home-page).
3. Click "Exit". The page of the project opens.
4. To add another page, click "New page", type the title and the address, for example `/contacts`, and click "Create". Click the row of the page to open it in the builder.

![The page of the project with two pages of the site, "New page" is outlined](images/en/project.png)

The pages of the project are the menu of the site too. Drag the rows to change the order.

The "Request form", "Products" and "Contacts and requisites" blocks take the data of your site: a request from the site of a client comes to you. Once the site has moved to its own domain, they take the data of the client.

## Show a site by a link

The client submits the site, and you approve it. Until then nobody but the client sees it.

What the client does on the page of the project:

1. Clicks "Access: Only me", chooses "By link" and clicks "Save".
2. Clicks "Submit for approval", chooses a picture for the cover, frames the part to keep and clicks "Crop".
3. Clicks "Submit for approval" again.

What you do:

1. Open "Templates" in the admin area. The number in the menu tells how many sites wait for you.

   ![The Templates section with the site of a client, the number in the menu is outlined](images/en/templates.png)

2. Click the name of the site, then "Pages of the version", and look through the site.
3. Click "Publish". To refuse, type the reason and click "Reject". The client gets a notice with your decision.

   ![The window of the site, "Pages of the version" and "Publish" are outlined](images/en/decision.png)

The client now has the "Open by link" button on the page of the project. The link opens without signing in, search engines don't show such sites.

- If the client changes the site, the link still opens the approved version. To show the changes, the client submits the site again
- To take a site down, open it in "Templates", type the reason and click "Withdraw". The client does the same by choosing the access "Only me"

## Fill the template catalog

Clients start faster from a finished site. Put your own templates into the catalog:

1. Build a site in your "Projects".
2. Choose the access "By link and in the template catalog", submit the project and approve it in "Templates".

The template appears on the "Builder" page of the site:

![The website builder page: "Create a site" and a template](images/en/catalog.png)

A visitor opens the template and clicks "Create your own project". After the sign-in the copy is in the "Projects" of the visitor, the template stays as it was.

![The template opened by a visitor, "Create your own project" is outlined](images/en/show.png)

Clients can choose this access too. Their sites get into the catalog only after your approval, the name of the author isn't shown.

## Hand a finished site over to a client

1. Open the project. Only a project with the access "Only me" is handed over.
2. Click "Hand over" and type the email the client signs in with.
3. The client opens "Projects" and clicks "Accept" within 7 days.

The project moves to the client and disappears from your "Projects". Clients hand projects over to each other the same way.

## Move the site to the domain of the client

1. Open the project and click "Download". The browser saves a ZIP file. Only the owner of the project downloads it.
2. [Install AdzerCMS](../../../docs/installation.md) on the domain of the client with the "Site pages" and "Page builder" modules.
3. On the new site open "Site" in the admin area, click "Upload project" and choose the file.

   ![The Site section, "Upload project" is outlined](images/en/upload.png)

4. The pages come unpublished, and the menu gets their items. Look through each page, check "Published" and click "Save".

Pages for your own site can be built in a project and uploaded the same way.

## Limits

- 20 projects for a user
- 50 pages and 200 pictures in a project
- 2 MB of texts and design in a project, without pictures

## If something doesn't work

- "Create a site" opens the sign-in, and there is no way to sign up. Turn on "Users sign up themselves" in "Settings" → "General"
- The project has no "Submit for approval" button. The access is "Only me", choose another one
- The project has no "Hand over" button. The access isn't "Only me", or the project is being handed over already
- The hand-over answers "No registered user has the email". The client hasn't signed up or signs in with another email
- "Upload project" answers that addresses are taken. The site already has pages at these addresses. Change their addresses or delete them and upload the file again
