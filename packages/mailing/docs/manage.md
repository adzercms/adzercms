# Mailings to clients

English | [Русский](manage.ru.md)

How to write to all clients of an AdzerCMS site at once after the [notices are set up](guide.md): mailings, their journal and letters that come back. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Send a mailing

1. Open "Notices".
2. Leave "first available to the user" in "Channel", or choose one, for example "Email". "Recipients" shows how many people will get the message, the line over it says when they were counted, "Refresh" counts them again. Administrators are among them.
3. Type the message, up to 536 characters, and press "Send".

![A mailing: the number of recipients, the message and the Send button are outlined](images/en/broadcast.png)

The mailing leaves within a minute, in quiet hours after they end. Until then it is in "Broadcast queue", the button with the trash can cancels it:

![The mailing in the queue, the trash can is outlined](images/en/queue.png)

- If you leave "first available to the user", the message is also kept in "Notifications" of the client's account
- If you choose a channel, only those who have it get the message
- A Russian SMS holds 70 characters. The operator counts a longer message as several SMS

Don't send advertising this way. It needs the consent of the client, and a mailing goes to everyone. Shop promotions are sent by the "Promotions and partners" module, only to those who have agreed.

## See what has arrived

"Notices" keeps all messages of the site, not only mailings: each channel has a tab with its journal. Open the tab of the channel, then find a client or select a period and a result.

![The journal of email: the letters of the mailing, the Sent mark is outlined](images/en/journal.png)

- "Sent" — the mail service, the messenger or the operator has taken the message
- "Failed" — it hasn't, the reason is below
- "Awaiting the end of quiet hours" — the message goes when they end

To see everything one client has got, open the client in "Users" → "Notices".

The journal is kept for as many days as "Settings" → "Mail and notices" → "Keep notices, days" says.

## Learn about letters that come back

A letter to an address with a mistake is accepted by your mail service and comes back later. To let the site know about it, give it a mailbox for such letters:

1. Create a separate mailbox, for example `bounces@example.com`. The site deletes everything that comes there.
2. Type its address, its IMAP server and its login with the password in "Settings" → "Mail and notices" → "Bounce mailbox".

A returned letter becomes "Failed" in the journal with the reason. If there is no such address, the site stops sending notices to it and asks the client to change the email or to check it, and the page of the client in "Users" shows since when letters bounce.

If letters stop leaving after this, your mail service doesn't let the site send them on behalf of the bounce mailbox. Clear these fields.

## If a client doesn't want notices

The client clears the unnecessary channels in the account, "Profile" → "Notices":

![The channels of the client's notices with checkboxes](images/en/channels.png)

There is no need to disconnect Telegram for this. A client who signs in only through Telegram can't disconnect it: the site asks to set a password first, or there will be no way to sign in.

Codes and password links come even when all the channels are cleared.

## Check the SMS balance

With "SMSPilot", open "Notices" → "Journal" → "SMS" and press "Refresh" in "Message gateway": the site shows the balance and the sender names. The balance of MTS Marketolog is only in its own account.
