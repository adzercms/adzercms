# Installation

English | [Русский](installation.ru.md)

What the server needs is listed in [Requirements](../README.md#requirements).

## New site

1. Create the project. The template installs the core, admin panel, customer account area and theme, and enables them in `.env`:

   ```sh
   composer create-project adzercms/skeleton my-site --stability=dev
   cd my-site
   ```

2. Create an empty database and write the site settings into `.env.local`, git ignores this file. What each line means is in [Environment](#environment):

   ```dotenv
   APP_SECRET=change-me-to-a-random-string
   DEFAULT_URI=https://example.com
   DATABASE_URL="postgresql://adzercms:password@127.0.0.1:5432/adzercms?serverVersion=17.6&charset=utf8"
   ```

3. Put the site under git. The first commit builds the site and creates its tables; without git, run `vendor/bin/adzercms-refresh` instead:

   ```sh
   git init
   git config core.hooksPath .githooks
   git config adzercms.php /usr/bin/php8.4
   git add -A
   git commit -m 'Site'
   ```

4. Create an administrator. The password comes through stdin:

   ```sh
   read -rs PASSWORD
   printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
   ```

5. Set up the [web server](#web-server). To look at the site on your own computer without one, run `vendor/bin/adzercms-serve 127.0.0.1:8080` and open `http://127.0.0.1:8080`.
6. Add the [scheduler](#scheduler) line to the crontab.
7. Sign in at `https://example.com/login` and open the admin panel at `https://example.com/admin`.

Further features are turned on as [modules](modules.md).

## Environment

Site settings go into `.env.local`:

- `APP_SECRET` — a random string, `openssl rand -hex 32` gives one. It encrypts the secrets in the database: keep it when the site moves
- `DEFAULT_URI` — the site address; links in emails sent by the scheduler start with it, and a site without a name goes by its host
- `DATABASE_URL` — an empty database. For MySQL and MariaDB add `charset=utf8mb4` and the full server version in `serverVersion`; create a PostgreSQL database with the ICU locale provider and the `und` locale

Optional ones:

```dotenv
SITE_URI=https://example.com
SYMFONY_TRUSTED_HOSTS='^old\.example\.com$'
SESSION_DSN=redis://127.0.0.1:6379
GEOIP_CITY_DB=/usr/share/GeoIP/GeoLite2-City.mmdb
```

- `SITE_URI` — the address of the public site when it lives on its own domain, for example `https://example.com` with the cabinet at `DEFAULT_URI=https://my.example.com`. Public pages then open only on the site domain and the cabinet only on its own one, a link to the other domain leads there. Without it both live on one domain
- `SYMFONY_TRUSTED_HOSTS` — the other names the site answers by, regular expressions separated by commas. The hosts of `DEFAULT_URI` and `SITE_URI` need no entry; a request to any other name gets 400. A name the web server redirects needs none either
- `SESSION_DSN` — a Valkey or Redis server for sessions; without it they are stored in files
- `GEOIP_CITY_DB` — the GeoLite2-City database; without it the sign-in city isn't shown
- `FILES_DIR` — where the site keeps the files it creates, `var/files/<environment>` by default

## Web server

The document root is `public/`. Apache takes the rest from `public/.htaccess`; nginx needs these lines in the `server` block, with the path to the site and the PHP-FPM socket of your own:

```nginx
root /path/public;
client_max_body_size 16m;

location / {
    try_files $uri /index.php$is_args$args;
}

location ~ ^/index\.php(/|$) {
    internal;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

Uploads also have to fit the limits of PHP: `upload_max_filesize` for one file and `post_max_size` for the whole request. By default PHP takes files up to 2 MB, while the site itself allows attachments up to 10 MB; raise both PHP limits, and `client_max_body_size` with them, to the size you need.

The web process writes only to `var/cache`, `var/files`, `var/lock`, `var/log` and `var/share`. Close the rest of the site to it for writing, `var/build` with the compiled cache included: by a separate PHP-FPM user, by `ReadOnlyPaths=` and `ReadWritePaths=` of its systemd unit or by Landlock. The hooks, the scheduler and the console run as the owner of the files.

## Git and updates

The engine updates with a commit of `composer.lock`:

```sh
composer update --no-install
git commit -m 'Engine update' composer.json composer.lock
```

The hook of the commit installs the new dependencies. A site outside git runs `vendor/bin/adzercms-refresh` right after `composer update --no-install`.

How a change reaches the site:

- The `post-commit` and `post-merge` hooks run `vendor/bin/adzercms-refresh` after every commit and `git pull`. It brings the site in line with the code in a copy of the tree in `var/next`: installs dependencies from a changed `composer.lock` and packages with new patches in `patches.lock.json` (cweagans/composer-patches), builds a new cache, importmap libraries and assets; then moves the dependencies and the build into the site, runs migrations and switches the site to the new build. Without `.env.local` it does nothing
- A changed `composer.lock` or `patches.lock.json` reaches the site only after the check of the copy by its own scripts, so an update brings its own check: the dependencies and patched packages of the copy, its importmap libraries, `vendor/bin/adzercms-check` and every test suite by `vendor/bin/adzercms-suites`. A refusal leaves the site as it was. The suites need an empty test database in `.env.test.local`: `DATABASE_URL=...`. They run side by side in copies of the tree, by the number of available processors, one per gigabyte of free memory at most, or by `ADZERCMS_LANES`; each next copy takes a database of its own, `<database>_1` and on, and without the right to create it the suites go one after another. A site without modules of its own in `modules/` and without test suites in `phpunit.dist.xml` has nothing of its own to check, and its copy goes unchecked
- The script holds the site only for the move, the migrations and the switch: new jobs wait for the end while the site serves requests until the running jobs finish; then a request gets 503 with `Retry-After`, and the move starts once the running requests finish. Both entries include `config/hold.php` before the dependencies: it loads the hold check of the core, so an update of the core brings its own check
- If the move, a migration or the switch fails, the script puts the previous dependencies, build and assets back before it opens the site. Applied migrations stay
- The `pre-commit` hook blocks PHP with style errors, a migration that breaks the rules, a broken template or translation file, and secrets in `.env`
- `adzercms.php` in the git configuration is the PHP used by `bin/` scripts and hooks unless the `PHP_BINARY` environment variable sets it; plain `php` if neither is set
- If the site lives in a subdirectory of the repository, set `git config core.hooksPath <subdirectory>/.githooks`
- A module operation from the admin panel commits its changes itself: the `pre-commit` hook judges them while the site is held, its refusal ends the operation and returns the site; the `post-commit` hook runs once the site is open. Neither hook gets the variables of the `.env` files of the site. The hooks run by `git hook run`, so the operation needs git 2.36 or later

A deployment script brings the site to a fetched commit with `vendor/bin/adzercms-refresh --revision <commit>`: the copy takes the files the commit changes over the uncommitted edits of the tree, and the tree fast-forwards to it under the same hold; the `post-merge` hook of the repository runs once the site is open. A failure returns the previous commit too.

- `--set 'NAME=VALUE ...'` builds one module set per option in the same copy, then migrates and switches each
- `--ahead 'NAME=VALUE ...'` does the same for a set whose database no request of the site reads, such as a demo stand: its migrations and the check of its pages go before the hold, the hold only takes its build
- `--unchecked` skips the check of the copy for a commit already checked where it was made
- Arguments after `--` run as a command under the hold after the switch; its failure returns the site as well

## Scheduler

Add one line to the crontab of the user the site runs as; `/path` is the site directory:

```crontab
* * * * * /path/bin/php /path/bin/console adzercms:schedule
```

Every minute `adzercms:schedule` starts the due jobs of the core and the enabled modules, each in its own process, and skips a job still running from an earlier minute. The run exits right after starting them and each job enters the site by itself; the jobs write to the output of the run, which isn't suppressed, so the error of a failed job lands there. The exit code of the last run of each job is kept in `var/schedule/prod/<job name>`, the time it ended is the time of the file; a monitoring system reads failed jobs from there.

- A site without git has no `adzercms.php`: put `PHP_BINARY=/usr/bin/php8.4` at the top of the crontab
- Module operations need `composer` and `rsync` in the `PATH` of the crontab
- Job times follow the PHP time zone of the site

Jobs of the core:

- `adzercms:notices`, every 15 minutes — sends notifications held back by quiet hours and reads the bounce mailbox: a bounced email fails its notification, and the address is marked undeliverable
- `adzercms:indexnow`, every 10 minutes — once indexing is on, tells search engines through IndexNow which pages have changed
- `adzercms:sweep`, daily at 4:15 — removes old sign-in records, log entries, confirmations and uploads no form has taken, and the cache of module sets the site has left; it also applies email changes confirmed by password once their delay is over
- `adzercms:modules`, every minute — applies module operations from the admin panel and refreshes the module catalog from its repositories with the verified marks once a day

Jobs of the modules, if the modules are enabled:

- `adzercms:payments`, every 5 minutes — checks the status of unfinished payments with the payment service, cancels stale ones, returns the money of refunded ones and sends closing receipts
- `adzercms:shop`, every 5 minutes — cancels orders past their term of payment
- `adzercms:bank`, every 10 minutes — reads the bank statement and marks invoices as paid
- `adzercms:invoices`, daily at 3:10 — cancels invoices past their term of payment
- `adzercms:mailing`, every minute — sends the queued mailings outside quiet hours
- `adzercms:mobile`, every 15 minutes — drops the push tokens of devices that removed the app
- `adzercms:support`, daily at 3:10 — closes tickets the user hasn't answered for a long time
- `adzercms:pages`, daily at 4:40, and `adzercms:builder-projects`, daily at 4:50 — remove pictures no page uses any more; the latter also cancels project transfers nobody has accepted in time
- `adzercms:extensions`, daily at 3:20 — refreshes package descriptions in the extension catalog from their Composer repositories
- `adzercms:opotopo`, hourly at minute 30 — exports the module catalogs to [OPOTOPO](modules.md#sell-on-opotopo): sends new and changed items, archives the listings of dropped ones; run by hand, `--full` sends every item and `--catalog <name>` exports one catalog

## Real-time page updates

To let open pages show changes without reloading, [enable](modules.md#enable-a-module) the `realtime` module and a real-time server module, such as Centrifugo: `MODULES=Realtime`, `HUB_MODULE=Centrifugo`. The Centrifugo module reads the server address from `.env.local`:

```dotenv
REALTIME_URL=http://127.0.0.1:8000
REALTIME_WS_PATH=/connection/websocket
REALTIME_TOKEN_SECRET=
REALTIME_API_KEY=
```

- `REALTIME_URL` — the server API address the site sends events to
- `REALTIME_WS_PATH` — the path on the site domain that the web server proxies to the Centrifugo WebSocket
- `REALTIME_TOKEN_SECRET` — the server's `client.token.hmac_secret_key`, `REALTIME_API_KEY` — `http_api.key`
- The server needs the `personal` namespace with `allow_user_limited_channels` and `allow_subscribe_for_client`, and the `staff` namespace, both with history and `force_recovery`

Without a server module or its settings, pages update only on reload.

## Push notifications to the mobile app

The site's mobile app gets push notifications with the `mobile` module and a push delivery module. The Expo module delivers through Expo Push Service and takes an access token of the Expo account that owns the app project:

```dotenv
MODULES=Mobile
PUSH_MODULE=Expo
```

```sh
printf '%s' "$EXPO_ACCESS_TOKEN" | bin/console adzercms:setting push.expo.access_token --stdin
```

Turn on enhanced security for push notifications in the Access tokens settings of the Expo account, so that Expo delivers only notifications sent with the token. Without a delivery module or its token, the site doesn't take push tokens from the app.

## Console

- `adzercms:admin <login>` — makes a user an administrator or creates a new one, the password comes through `--stdin`
- `adzercms:setting [key] [value]` — shows and changes settings; secrets come only through `--stdin`
- `adzercms:setting --export` and `adzercms:setting --import` — move settings to another database as JSON. Secrets stay encrypted by `APP_SECRET`, so the other site needs the same key
- `adzercms:cache` — switches the site to a fresh cache build, with `--migrate` it migrates the database first; `--prune` removes builds no process uses
- `adzercms:failing <file>` — opens the home page, the login page and a page of each kind on the site and writes the routes that answer with a server error to the file; with that file in `--failing`, `adzercms:cache` refuses the switch when any other page fails
- `adzercms:bot:token <module>` — prints the token of an enabled bot for a script of yours that writes through it
- `adzercms:digest` — with the `support` module, prints the operators' to-do list as JSON
