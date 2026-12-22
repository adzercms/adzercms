# Installation

English | [Русский](installation.ru.md)

## New project

```sh
composer create-project adzercms/skeleton my-site --stability=dev
cd my-site
```

The template installs the core, admin panel, customer account area and theme, and enables them in `.env`.

## Environment

Site settings go into `.env.local`:

```dotenv
APP_SECRET=change-me-to-a-random-string
DEFAULT_URI=https://example.com
DATABASE_URL="postgresql://adzercms:password@127.0.0.1:5432/adzercms?serverVersion=17.6&charset=utf8"
SESSION_DSN=redis://127.0.0.1:6379
GEOIP_CITY_DB=/usr/share/GeoIP/GeoLite2-City.mmdb
```

- `APP_SECRET` — a random string, `openssl rand -hex 32` gives one
- `DEFAULT_URI` — the site address; links in emails sent by the scheduler start with it
- `SITE_URI` is optional: the address of the public site when it lives on its own domain, for example `https://example.com` with the cabinet at `DEFAULT_URI=https://my.example.com`. Public pages then open only on the site domain and the cabinet only on its own one, a link to the other domain leads there. Without it both live on one domain
- `DATABASE_URL` — an empty database. For MySQL and MariaDB add `charset=utf8mb4` and the full server version in `serverVersion`; create a PostgreSQL database with the ICU locale provider and the `und` locale
- `SESSION_DSN` and `GEOIP_CITY_DB` are optional: without them sessions are stored in files and the sign-in city isn't shown
- `FILES_DIR` is optional: where the site keeps the files it creates, `var/files/<environment>` by default

Environment variables decide which modules are enabled: [Modules](modules.md). Tests and static analysis don't read `.env.local`, so repeat module list changes in `.env.test`.

## Real-time page updates

To let open pages show changes without reloading, enable the `realtime` module and a real-time server module. The Centrifugo module reads the server address from `.env.local`:

```dotenv
HUB_MODULE=Centrifugo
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

Turn on enhanced security for push notifications in the Access tokens settings of the Expo account, so that Expo delivers only notifications sent with the token. The [scheduler](#scheduler) runs `adzercms:mobile`, which drops the tokens of devices that removed the app. Without a delivery module or its token, the site doesn't take push tokens from the app.

## Git and updates

```sh
git init
git config core.hooksPath .githooks
git config adzercms.php /usr/bin/php8.4
git add -A
git commit -m 'Site'
```

- `adzercms.php` — the PHP used by `bin/` scripts and hooks unless the `PHP_BINARY` environment variable sets it; plain `php` if neither is set
- The `pre-commit` hook blocks PHP with style errors, a migration that breaks the rules, a broken template or translation file, and secrets in `.env`
- The `post-commit` and `post-merge` hooks run `vendor/bin/adzercms-refresh` after every commit and `git pull`. It brings the site in line with the code in a copy of the tree in `var/next`: installs dependencies from a changed `composer.lock` and packages with new patches in `patches.lock.json` (cweagans/composer-patches), builds a new cache, importmap libraries and assets; then moves the dependencies and the build into the site, runs migrations and switches the site to the new build. Without `.env.local` it does nothing
- A changed `composer.lock` or `patches.lock.json` reaches the site only after the check of the copy by its own scripts, so an update brings its own check: the dependencies and patched packages of the copy, its importmap libraries, `vendor/bin/adzercms-check` and every test suite in its own process by `vendor/bin/adzercms-suites`. A refusal leaves the site as it was. The suites need an empty test database in `.env.test.local`: `DATABASE_URL=...`. A site without modules of its own in `modules/` and without test suites in `phpunit.dist.xml` has nothing of its own to check, and its copy goes unchecked
- The script holds the site only for the move, the migrations and the switch: new jobs wait for the end while the site serves requests until the running jobs finish; then a request gets 503 with `Retry-After`, and the move starts once the running requests finish. Both entries include `config/hold.php` before the dependencies: it loads the hold check of the core, so an update of the core brings its own check
- A deployment script brings the site to a fetched commit with `vendor/bin/adzercms-refresh --revision <commit>`: the copy takes the files the commit changes over the uncommitted edits of the tree, and the tree fast-forwards to it under the same hold; the `post-merge` hook of the repository runs once the site is open. `--set 'NAME=VALUE ...'` builds one module set per option in the same copy, then migrates and switches each; `--unchecked` skips the check of the copy for a commit already checked where it was made; arguments after `--` run as a command under the hold after the switch
- If the move, a migration, the switch or that command fails, the script puts the previous dependencies, build and assets back before it opens the site, and with `--revision` the previous commit too. Applied migrations stay
- A module operation from the admin panel commits its changes itself: the `pre-commit` hook judges them while the site is held, its refusal ends the operation and returns the site; the `post-commit` hook runs once the site is open. Neither hook gets the variables of the `.env` files of the site. The hooks run by `git hook run`, so the operation needs git 2.36 or later
- If the site lives in a subdirectory of the repository, set `git config core.hooksPath <subdirectory>/.githooks`
- The web server document root is `public/`
- The web process writes only to `var/cache`, `var/files`, `var/lock`, `var/log` and `var/share`. Close the rest of the site to it for writing, `var/build` with the compiled cache included: by a separate PHP-FPM user, by `ReadOnlyPaths=` and `ReadWritePaths=` of its systemd unit or by Landlock. The hooks, the scheduler and the console run as the owner of the files

Create an administrator (the password comes through stdin):

```sh
printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
```

The engine updates with `composer update --no-install` and a commit of `composer.lock`: the refresh of the hook installs the new dependencies in its copy. A site outside git runs `vendor/bin/adzercms-refresh` right after the update.

## Scheduler

Add one line to the crontab of the user the site runs as; `/path` is the site directory. Every minute `adzercms:schedule` starts the due jobs of the core and the enabled modules, each in its own process, and skips a job still running from an earlier minute. The run exits right after starting them and each job enters the site by itself; the jobs write to the output of the run, which isn't suppressed, so the error of a failed job lands there. The exit code of the last run of each job is kept in `var/schedule/prod/<job name>`, the time it ended is the time of the file; a monitoring system reads failed jobs from there.

```crontab
* * * * * /path/bin/php /path/bin/console adzercms:schedule
```

- The command-line PHP needs the `pcntl` and `posix` extensions: the jobs branch off the loaded run, and a module operation runs Composer without a loaded site next to it
- A site without git has no `adzercms.php`: put `PHP_BINARY=/usr/bin/php8.4` at the top of the crontab
- Module operations need `composer` and `rsync` in the `PATH` of the crontab
- Job times follow the PHP time zone of the site

Jobs of the core:

- `adzercms:notices`, every 15 minutes — sends notifications held back by quiet hours and reads the bounce mailbox: a bounced email fails its notification, and the address is marked undeliverable
- `adzercms:sweep`, daily at 4:15 — removes old sign-in records, log entries and confirmations, and the cache of module sets the site has left; it also applies email changes confirmed by password once their delay is over
- `adzercms:modules`, every minute — applies module operations from the admin panel and refreshes the module catalog from its repositories with the verified marks once a day

Jobs of the modules, if the modules are enabled:

- `adzercms:payments`, every 5 minutes — checks the status of unfinished payments with the payment service
- `adzercms:mailing`, every minute — sends the queued mailings outside quiet hours
- `adzercms:support`, daily at 3:10 — closes tickets the user hasn't answered for a long time
- `adzercms:extensions`, daily at 3:20 — refreshes package descriptions in the extension catalog from their Composer repositories
- `adzercms:opotopo`, hourly at minute 30 — exports the module catalogs to [OPOTOPO](modules.md#sell-on-opotopo): sends new and changed items, archives the listings of dropped ones; run by hand, `--full` sends every item and `--catalog <name>` exports one catalog

## Console

- `adzercms:admin <login>` — makes a user an administrator or creates a new one, the password comes through `--stdin`
- `adzercms:setting [key] [value]` — shows and changes settings; secrets come only through `--stdin`
- `adzercms:setting --export` and `adzercms:setting --import` — move settings to another database as JSON. Secrets stay encrypted by `APP_SECRET`, so the other site needs the same key
- `adzercms:cache` — switches the site to a fresh cache build, with `--migrate` it migrates the database first; `--prune` removes builds no process uses
- `adzercms:failing <file>` — opens the home page, the login page and a page of each kind on the site and writes the routes that answer with a server error to the file; with that file in `--failing`, `adzercms:cache` refuses the switch when any other page fails
