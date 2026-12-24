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

Three settings in `.env.local` are required:

- `APP_SECRET` — a random string, `openssl rand -hex 32` creates one. The site encrypts the secrets in the database with it, so when you move the site, move it along with the database
- `DEFAULT_URI` — the site address. Links in emails start with it, and while the site has no name, its domain is shown instead
- `DATABASE_URL` — the address of an empty database. For MySQL and MariaDB add `charset=utf8mb4` and the full server version in `serverVersion`. Create a PostgreSQL database with the ICU locale provider and the `und` locale

Add the others if you need them:

- `SITE_URI` — the address of the public site when the customer account area opens on another domain. For example, the site is `SITE_URI=https://example.com` and the account area is `DEFAULT_URI=https://my.example.com`. Without `SITE_URI` they share one domain
- `SYMFONY_TRUSTED_HOSTS` — other domains the site should open on, as regular expressions separated by commas: `'^old\.example\.com$'`. The domains of `DEFAULT_URI` and `SITE_URI` are already allowed, on any other a visitor gets error 400. A domain the web server itself redirects from doesn't need to be listed
- `SESSION_DSN` — the address of Valkey or Redis for sessions, such as `redis://127.0.0.1:6379`. Without it sessions are stored in files
- `GEOIP_CITY_DB` — the path to the GeoLite2-City database, such as `/usr/share/GeoIP/GeoLite2-City.mmdb`. Without it the sign-in city isn't shown
- `FILES_DIR` — the directory for the files the site creates. The default is `var/files/<environment>`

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

The site allows attachments up to 10 MB, while PHP takes files up to 2 MB by default. In PHP, raise `upload_max_filesize`, the limit of one file, and `post_max_size`, the limit of the whole request. `client_max_body_size` in nginx has to be at least `post_max_size`.

To keep a vulnerability in the site from being used to replace its code, forbid PHP-FPM to write to the site files. It only needs to write to `var/cache`, `var/files`, `var/lock`, `var/log` and `var/share`. You can do this with a separate PHP-FPM user, with `ReadOnlyPaths=` and `ReadWritePaths=` in its systemd unit or with Landlock. Run git hooks, the scheduler and the console as the owner of the files.

## Git and updates

A site under git updates by itself after every commit and `git pull`: a hook builds the new version next to the running one, runs migrations and switches the site over. Without git, the `vendor/bin/adzercms-refresh` command does the same.

### Update the engine

1. Update the package versions in `composer.lock` without installing them yet:

   ```sh
   composer update --no-install
   ```

2. Commit the change, or run `vendor/bin/adzercms-refresh` if there is no git:

   ```sh
   git commit -m 'Engine update' composer.json composer.lock
   ```

The site works while the new version is being built. It closes only to move the files and run migrations, and visitors get a 503 response during that time.

If the new version fails to build or to pass the tests, the site stays on the previous one. After an error while moving files or running migrations the previous version comes back, but migrations that have already run are not rolled back. The commit stays in both cases: fix the error and commit the fix.

### Check updates with tests

If the site has its own modules in `modules/` or test suites in `phpunit.dist.xml`, the hook runs all the tests and `vendor/bin/adzercms-check` on the new version before it updates packages. An update with an error doesn't reach the site.

Create a separate empty database for the tests and set it in `.env.test.local`:

```dotenv
DATABASE_URL="postgresql://adzercms:password@127.0.0.1:5432/adzercms_test?serverVersion=17.6&charset=utf8"
```

Let the database user create databases, and the tests run in parallel: `adzercms_test_1`, `adzercms_test_2` and the following databases are created automatically. The number of parallel runs depends on the processors and free memory, the `ADZERCMS_LANES` variable sets your own.

Package patches installed by `cweagans/composer-patches` are checked the same way: a change of `patches.lock.json` starts an update too.

### Set up the hooks

- `git config core.hooksPath .githooks` turns the hooks on. If the site is in a subdirectory of the repository, use `<subdirectory>/.githooks`
- `git config adzercms.php /usr/bin/php8.4` sets the PHP for the hooks and the scripts in `bin/`. The `PHP_BINARY` environment variable takes precedence over it, and without either one `php` is run
- The `pre-commit` hook rejects PHP with style errors, a migration that breaks the rules, a broken template or translation file and a secret in `.env`
- In a copy of the repository without `.env.local`, such as a developer's computer, the hook updates nothing
- [Installing modules from the admin panel](modules.md#enable-a-module-from-the-admin-panel) needs git 2.36 or later, because it ends with a commit

### Deploy a commit with a script

A deployment script doesn't need `git pull`. Fetch the commit and pass it to the update command:

```sh
git fetch
vendor/bin/adzercms-refresh --revision origin/main
```

It fast-forwards the branch to that commit and updates the site. Uncommitted changes in the site directory are kept. After an error both the site and the previous commit come back.

- `--unchecked` skips the tests if the commit has already been checked in CI
- `-- <command>` runs your command after the switch, while the site is still closed. If it fails, the previous version comes back
- `--set 'NAME=VALUE ...'` is for one directory that serves several sites with different modules and databases. Repeat the option for each site with its environment variables
- `--ahead 'NAME=VALUE ...'` does the same for a site without visitors, such as a demo. Its migrations run in advance and don't make the pause of the others longer

## Scheduler

The scheduler sends delayed notifications, checks payments, installs modules from the admin panel and runs other jobs on time. Add this line to the crontab of the owner of the site files, `/path` is the site directory:

```crontab
* * * * * /path/bin/php /path/bin/console adzercms:schedule
```

- For a site without git, add the line `PHP_BINARY=/usr/bin/php8.4` at the top of the crontab
- To install modules from the admin panel, the `PATH` of the crontab has to include `composer` and `rsync`
- Job times follow the PHP time zone
- Messages of the jobs and their errors go to the output of cron, `MAILTO` sends them by email
- For monitoring there are `var/schedule/prod/<job name>` files: a file holds the exit code of the last run, and its modification time shows when the job ended

Jobs of the core:

- `adzercms:notices`, every 15 minutes — sends notifications delayed by quiet hours and reads the mailbox where undelivered emails return. Such a notification is marked failed, and the address undeliverable
- `adzercms:indexnow`, every 10 minutes — once indexing is on, tells search engines through IndexNow which pages have changed
- `adzercms:sweep`, daily at 4:15 — removes old log and sign-in records, old confirmations, files that were uploaded but never saved, and unneeded cache. It also changes the email of those who confirmed the change by password, once the delay is over
- `adzercms:modules`, every minute — installs, updates and removes modules as told in the admin panel, and refreshes the extension catalog once a day

Jobs of the modules, if the modules are enabled:

- `adzercms:payments`, every 5 minutes — checks the status of unfinished payments with the payment service, cancels stale ones, returns the money of refunded ones and sends closing receipts
- `adzercms:shop`, every 5 minutes — cancels orders past their term of payment
- `adzercms:bank`, every 10 minutes — reads the bank statement and marks invoices as paid
- `adzercms:invoices`, daily at 3:10 — cancels invoices past their term of payment
- `adzercms:mailing`, every minute — sends the queued mailings outside quiet hours
- `adzercms:mobile`, every 15 minutes — stops sending push notifications to devices where the app has been removed
- `adzercms:support`, daily at 3:10 — closes tickets the user hasn't answered for a long time
- `adzercms:pages`, daily at 4:40, and `adzercms:builder-projects`, daily at 4:50 — remove pictures no page uses any more; the latter also cancels project transfers nobody has accepted in time
- `adzercms:extensions`, daily at 3:20 — refreshes package descriptions in the extension catalog from their Composer repositories
- `adzercms:opotopo`, hourly at minute 30 — exports products to [OPOTOPO](modules.md#sell-on-opotopo). Run by hand, `--full` sends all products instead of only the changed ones, `--catalog <name>` sends the products of one catalog

## Real-time page updates

To let open pages show changes without reloading, [enable](modules.md#enable-a-module) the `realtime` module and a real-time server module, such as Centrifugo: `MODULES=Realtime`, `HUB_MODULE=Centrifugo`. Write the server address and its keys into `.env.local`:

```dotenv
REALTIME_URL=http://127.0.0.1:8000
REALTIME_WS_PATH=/connection/websocket
REALTIME_TOKEN_SECRET=
REALTIME_API_KEY=
```

- `REALTIME_URL` — the server API address the site sends events to
- `REALTIME_WS_PATH` — the path on the site domain that the web server proxies to the Centrifugo WebSocket
- `REALTIME_TOKEN_SECRET` — `client.token.hmac_secret_key` from the Centrifugo settings, `REALTIME_API_KEY` — `http_api.key`

In the Centrifugo settings, create the `personal` and `staff` namespaces, turn on history and `force_recovery` for both, and for `personal` also `allow_user_limited_channels` and `allow_subscribe_for_client`.

Until the server is connected, changes are visible after a page reload.

## Push notifications to the mobile app

The site's mobile app gets push notifications with the `mobile` module and a delivery module. The Expo module delivers them through Expo Push Service:

```dotenv
MODULES=Mobile
PUSH_MODULE=Expo
```

1. In the Expo account that owns the app project, open Access tokens, create a token and turn on Enhanced security for push notifications. Expo then accepts only notifications sent with this token.
2. Give the token to the site:

   ```sh
   printf '%s' "$EXPO_ACCESS_TOKEN" | bin/console adzercms:setting push.expo.access_token --stdin
   ```

Without a delivery module or the token, the app can't subscribe to notifications.

## Console

- `adzercms:admin <login>` — makes a user an administrator or creates a new one, the password comes through `--stdin`
- `adzercms:setting [key] [value]` — shows and changes settings; secrets come only through `--stdin`
- `adzercms:setting --export` and `adzercms:setting --import` — move settings to another database as JSON. Secrets stay encrypted by `APP_SECRET`, so the other site needs the same key
- `adzercms:cache` — rebuilds the cache and switches the site to it. With `--migrate` it runs database migrations first, with `--prune` it removes old cache builds
- `adzercms:bot:token <module>` — prints the token of an enabled bot for a script of yours that writes through it
- `adzercms:digest` — with the `support` module, prints the operators' to-do list as JSON
