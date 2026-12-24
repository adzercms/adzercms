# Pages that update without reloading

English | [Русский](guide.ru.md)

How to make open pages of an AdzerCMS site show changes by themselves: a new order appears in the open list of orders within a second, nobody reloads the page. You don't have to be a programmer, but you need root access to the server of the site: Centrifugo, a free program that keeps the connection with the open pages, runs there. A hosting plan without such access won't do.

Only people who have signed in get the updates:

- Administrators: orders, leads, tickets, transfers that wait for confirmation, operations of extensions and the numbers in the menu
- Users in their account: tickets, the balance and notices

Without Centrifugo the site works as usual, a change is visible after the page is reloaded.

## Install Centrifugo

1. On Debian or Ubuntu open the page of the [latest version](https://github.com/centrifugal/centrifugo/releases/latest), copy the link to the file that ends with `_amd64.deb`, download the file to the server and install it:

   ```sh
   curl -LO <link>
   sudo apt install ./centrifugo_*_amd64.deb
   ```

   For another system or an ARM processor follow the [instructions of Centrifugo](https://centrifugal.dev/docs/getting-started/installation).

2. Create two keys, run the command twice:

   ```sh
   openssl rand -hex 32
   ```

3. Replace the content of `/etc/centrifugo/config.json` with your keys and the address of your site:

   ```json
   {
     "http_server": {"address": "127.0.0.1"},
     "client": {
       "token": {"hmac_secret_key": "<first key>"},
       "allowed_origins": ["https://example.com"]
     },
     "http_api": {"key": "<second key>"},
     "channel": {
       "namespaces": [
         {
           "name": "personal",
           "allow_user_limited_channels": true,
           "allow_subscribe_for_client": true,
           "history_size": 20,
           "history_ttl": "300s",
           "force_recovery": true
         },
         {
           "name": "staff",
           "history_size": 20,
           "history_ttl": "300s",
           "force_recovery": true
         }
       ]
     }
   }
   ```

   If the site opens at several addresses, list all of them in `allowed_origins`. Leave the `channel` section as it is: the site uses these names.

4. Close the file with the keys from other users of the server and restart Centrifugo:

   ```sh
   sudo chown root:centrifugo /etc/centrifugo/config.json
   sudo chmod 640 /etc/centrifugo/config.json
   sudo systemctl restart centrifugo
   systemctl status centrifugo
   ```

   The status shows `active (running)`.

## Set up the web server

Browsers connect to Centrifugo through the web server, at the address of the site.

For nginx add these lines to the `server` block of the site, check the settings with `sudo nginx -t` and apply them with `sudo systemctl reload nginx`:

```nginx
location = /connection/websocket {
    proxy_pass http://127.0.0.1:8000;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
}
```

For Apache 2.4.47 or newer turn on the modules with `sudo a2enmod proxy proxy_http`, add this line to the `VirtualHost` of the site and restart Apache with `sudo systemctl restart apache2`:

```apache
ProxyPass "/connection/websocket" "http://127.0.0.1:8000/connection/websocket" upgrade=websocket
```

## Connect the site

1. Open "Extensions" in the admin area, find "Centrifugo" and press "Install". The site installs "Live pages" together with it. The installation starts within a minute, the "Operations" tab shows its progress.
2. Add four lines to `.env.local` in the directory of the site:

   ```dotenv
   REALTIME_URL=http://127.0.0.1:8000
   REALTIME_WS_PATH=/connection/websocket
   REALTIME_TOKEN_SECRET=<first key>
   REALTIME_API_KEY=<second key>
   ```

If browsers connect to Centrifugo at an address of its own, write the whole address into `REALTIME_WS_PATH`, such as `wss://live.example.com/connection/websocket`.

The site takes the changes of `.env.local` at once, nothing has to be restarted.

## Check

Open "Orders" in the admin area. In a private window [place a test order](../../shop/docs/guide.md#place-a-test-order). The order appears in the open list by itself. Put the windows side by side: a page in a hidden tab updates only when you return to it.

If the site has no shop, open "Tickets" and write to support as a user.

## If the pages don't update

First look into `var/log/prod-<date>.log` in the directory of the site. When Centrifugo doesn't take an update, the site writes `Page updates not delivered` there with the reason:

- `HTTP/1.1 401`. `REALTIME_API_KEY` differs from `http_api.key`
- `unknown channel`. The `channel` section of the settings of Centrifugo differs from the one above
- `Failed to connect` or `Idle timeout`. Centrifugo doesn't run or runs at another address. Look at `systemctl status centrifugo` and check `REALTIME_URL`

If there is no such line, open the console of the browser on a page of the admin area:

- The connection to `/connection/websocket` failed with the code 403. Add the address of the site to `allowed_origins` and restart Centrifugo
- The connection failed with another code. The web server doesn't pass it to Centrifugo, check the lines from ["Set up the web server"](#set-up-the-web-server)
- The connection opens and closes at once, and `journalctl -u centrifugo` shows `invalid connection token`. `REALTIME_TOKEN_SECRET` differs from `hmac_secret_key`

If the pages of signed-in users open with an error and the log has `Provided key is too short`, `REALTIME_TOKEN_SECRET` is shorter than 32 characters.

To make the pages of your own module update, pass [the guide for developers](../../../docs/module-development/realtime.md) to the person who writes it.
