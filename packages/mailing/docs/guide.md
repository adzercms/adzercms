# Notices of the site

English | [Русский](guide.ru.md)

How to set up notices on an AdzerCMS site: letters, messages in Telegram and MAX, SMS. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## How the site chooses where to write

The site sends each notice one way, the first that suits the client:

1. Telegram or MAX, if the client has connected the messenger
2. SMS, if the site has an SMS module and the client has a phone
3. Email

If a message fails, the site takes the next way. Email is enough to start with, add the rest when you need it. SMS messages are paid: with an SMS module, a client with a phone and without a messenger gets SMS instead of letters.

## Connect email

1. Open "Settings" → "Mail and notices" → "Mail server".
2. Type the outgoing mail server, the port and the sender address and press "Save". Your mail service gives them.
3. Press "Change" under "Credentials", type the login and the password and save.

![The mail server settings, the server, the sender address and the Change button are outlined](images/en/mail.png)

## Connect Telegram

The bot writes only to those who have connected Telegram to their account, so it takes two modules: the sign-in connects the client, the bot sends the messages.

1. Open "Extensions", find "Telegram Login" and press "Install". Install "Telegram bot" the same way. If the site asks whether to go on with a version that isn't verified, press "Yes".
2. Open "Settings" → "Telegram Login", create a bot and copy its ID and secret by the steps in "Getting access". Turn the module on and save.

   ![The settings of the Telegram sign-in, the fields of the bot are outlined](images/en/telegram.png)

3. Open "Settings" → "Telegram bot", copy the token of the same bot by the steps on the page, turn the module on and save. With another bot the messages won't arrive.

   ![The settings of the Telegram bot, the switch and the token are outlined](images/en/telegram-bot.png)

Now the client presses "Connect" in the account, "Profile" → "Contacts", and confirms the sign-in in Telegram:

![The contacts of the client, the Connect button of Telegram is outlined](images/en/contacts.png)

You can't connect a client's Telegram yourself. Tell the clients where the button is, for example in a letter.

## Connect MAX

You need a verified profile of an organization, a sole trader or a self-employed person on the MAX partner platform.

1. Install "MAX bot" in "Extensions".
2. Open "Settings" → "MAX bot", create a bot and copy its token by the steps in "Getting access". MAX checks a new bot before it starts working.
3. Turn the module on and save.

The client presses "Connect" next to MAX in "Profile" → "Contacts" and starts the bot. The address of the site has to begin with `https://`, or the bot won't know that the client has started it.

## Connect SMS

1. Install "SMSPilot" or "MTS Marketolog" in "Extensions".
2. Open the module in "Settings", get the keys by the steps in "Getting access", turn the module on and save.

Codes that confirm a phone and restore a password go by SMS too.

## Set quiet hours

Fill in "Do not disturb from" and "Do not disturb until" in "Settings" → "Mail and notices", for example `22:00` and `09:00`. Notices of the night arrive in the morning. Codes, passwords and sign-in links come at once.

The hours follow the [time zone of the site](../../../docs/installation.md#prepare-the-server).

## Send a test message

1. Install "Mailings" in "Extensions". The menu of the admin area gets "Notices".
2. Connect your own Telegram or MAX in "Profile" → "Contacts".
3. Open "Notices", choose this messenger in "Channel", press "Refresh" and look at "Recipients". While you are the only one who has connected it, the number is 1.
4. Type a message and press "Send". It arrives within a minute.

Test email the same way only while the site has no clients, or they will all get your letter. If there are clients, press "Forgot password?" on the login page: the site writes to your email.

The notices are ready. How to write to all clients and see what has arrived is in [Mailings to clients](manage.md).

## If something doesn't work

- No letters. Open "Notices" → "Journal" → "Email": the reason is under "Failed". Mail services often want the sender address to be the same as the login
- Telegram: "This way of signing in is unavailable". Turn on "Telegram Login" in "Settings", not only the bot
- Telegram is connected, but messages don't arrive, and the journal says "Failed". Check that the token is of the same bot as in "Telegram Login". If it is, ask your hosting provider whether the server can open `api.telegram.org`
- Nothing arrives after quiet hours, mailings stay in the queue. The [scheduler](../../../docs/maintenance.md#scheduler) isn't running on the server. Send this link to the person who installed the site
