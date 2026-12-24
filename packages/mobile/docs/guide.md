# Mobile app of the site

English | [Русский](guide.ru.md)

How to connect a mobile app to an AdzerCMS site: the app shows data of the site and gets push notifications. You don't have to be a programmer or have any other special skills, access to the admin area of the site and to the Expo account of the app is enough.

You need two things that AdzerCMS doesn't have, order them from a developer:

- The app. Push notifications go through Expo Push Service, so the app has to get its push tokens from Expo
- A module of your site that gives data to the app and sends notifications. The modules of AdzerCMS do neither. How to write one is in [the guide for developers](../../../docs/module-development/mobile-app.md)

## Install the modules

Open "Extensions" in the admin area, find "Expo" and press "Install". The site installs "Mobile app" together with it. The installation starts within a minute, the "Operations" tab shows its progress.

If the app needs no notifications, install only "Mobile app". It has no settings.

## Connect push notifications

1. Sign in to the [Expo account](https://expo.dev/settings/access-tokens) that owns the project of the app, open "Access tokens" and create a token.
2. On the same page turn on the enhanced security for push notifications. Expo then delivers only notifications sent with this token, a stranger who learns the push token of a phone can't write to it.
3. Open "Settings" → "Expo" on the site, paste the token into "Access token" and press "Save".

## Check

1. Start the app on a phone and allow notifications. The app gives its push token to the site. If the app was started before you saved the access token, start it again.
2. Do what the module sends a notification about, for example publish a piece of news. The notification comes to the phone.

A notification goes to every phone with the app. The site doesn't know whose phone it is, so it can't write to one user.

## If a notification didn't come

Look into `var/log/prod-<date>.log` in the directory of the site or pass this list to the person who set the site up:

- `Push delivery failed` with `401`. The access token is wrong, create a new one and paste it into the settings
- `Push notifications refused` with `InvalidCredentials`. The developer of the app hasn't given Expo the keys of Google or Apple. The answer about a delivery comes 15 minutes after the notification was sent
- `Push notifications refused` with another reason. Find it in the [list of Expo](https://docs.expo.dev/push-notifications/sending-notifications/#push-receipt-errors)
- There are no such lines. The site has no push token of this phone: start the app again and check that notifications are allowed in the settings of the phone
