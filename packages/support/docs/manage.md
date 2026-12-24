# Answering clients

English | [Русский](manage.ru.md)

How to answer clients of an AdzerCMS site after the [support is started](guide.md): notices, answers, closing tickets, correcting mistakes and the knowledge base. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Answer a ticket

The site writes to all administrators when a client opens a ticket or replies to your answer. The number next to "Tickets" in the menu shows how many tickets await an answer.

1. Open the ticket in "Tickets".
2. Type the answer. The buttons over the field make text bold or italic, add a list or a quote.
3. If the knowledge base has a suitable article, press it under the field: its title and link are added to the answer. The site picks articles by the subject of the ticket, find others with "Knowledge base article".
4. Press "Send".

![The page of the ticket: the answer with a link to the article, the article and the Send button are outlined](images/en/reply.png)

The client gets a notice and sees the name of the department instead of yours. Two ticks next to the answer mean that the client has read it.

## Get a list of the day

Every morning at 9:00 the site sends administrators a list of what waits for them:

- tickets without an answer. A ticket that has been waiting for more than 24 hours is marked as overdue, change the term in "Settings" → "Customer support" → "Reply deadline, hours"
- overdue leads, if the "Website leads" module is installed
- bank payments without an invoice, if the "Invoices for companies" module is installed
- products refused by OPOTOPO, if the "OPOTOPO" module is installed

If nothing waits for you, there is no list.

## Close a ticket

Press "Close the ticket" when the question is solved. The client can close a ticket too. Closed tickets are on the "Archive" tab, "Reopen" brings a ticket back.

If the client hasn't replied to your answer for 7 days, the site closes the ticket itself and tells the client. Change the term in "Settings" → "Customer support" → "Auto-close after, days", 0 turns it off.

## Correct a mistake

- The client hasn't read the answer yet: press the pencil in the message and correct the text, or press the bin and delete it
- The client has read the answer: send another one with the correction
- The answer has a password, another client's data or a wrong file: press "Redact" in the message and delete this piece of the text or check the file. Both you and the client see "removed by support" in its place

## Let another person answer

Tickets are answered by administrators. In "Users" open the user and choose the "Administrator" role. Administrators see the whole admin area, not only the tickets.

If a user sends spam, press "Restrict activity" on the page of the user: they can't write tickets and requests until the term ends.

## Keep the knowledge base

- Drag categories and articles in the lists to change their order on the site
- To show an article in the help window of the account on a certain page, type the path of the page in "Cabinet pages of the article, a path per line", for example `/support`
- To hide an article from the site, uncheck "Published"
- If you change the address or the category of an article, its old links stop working
- When you delete a category, its articles are deleted too
