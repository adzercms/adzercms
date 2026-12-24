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

   Replace `/usr/bin/php8.4` with the path to your PHP, `command -v php` prints it. The commit has worked if its output has the line `instance on build` and a number.

4. Create an administrator. The password comes through stdin:

   ```sh
   read -rs PASSWORD
   printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
   ```

5. Set up the [web server](#web-server). To look at the site on your own computer without one, run `vendor/bin/adzercms-serve 127.0.0.1:8080` and open `http://127.0.0.1:8080`.
6. Add the [scheduler](#scheduler) line to the crontab.
7. Sign in at `https://example.com/login` and open the admin panel at `https://example.com/admin`.
8. Go through the [first settings](#first-settings).

The address `https://example.com` opens the customer account area until the site has a home page. The `pages` module adds the home page and other pages, and further features come with [other modules](modules.md).

## First settings

In the admin panel, open Settings:

- Branding — the site name, logo and color
- Mail and notices — the outgoing mail server, its port, login and password, and the sender address. Until the server and the sender address are set, the site sends no emails, so a customer can't recover a forgotten password by email
- General → Search engine indexing — turn it on when the site is ready to be found. On a new site indexing is off, and `robots.txt` tells search engines not to visit it
- General → Site language — English or Russian for everyone. Until you choose, each visitor sees the language of their browser

An administrator creates customer accounts in the Users section. Customers can sign up themselves only on a site with the `shop` module: turn on Buyers register themselves in its settings.

## Environment

Three settings in `.env.local` are required:

- `APP_SECRET` — a random string, `openssl rand -hex 32` creates one. The site encrypts the secrets in the database with it, so keep it in the backup and move it together with the database and `var/files`
- `DEFAULT_URI` — the site address. The site puts this address into links in emails. Until you set a site name, visitors see the domain instead of the name
- `DATABASE_URL` — the address of an empty database. For MySQL and MariaDB add `charset=utf8mb4` and the full server version in `serverVersion`. Create a PostgreSQL database with the ICU locale provider and the `und` locale

Add the others if you need them:

- `SITE_URI` — the address of the public site when the customer account area opens on another domain. For example, the site is `SITE_URI=https://example.com` and the account area is `DEFAULT_URI=https://my.example.com`. If `SITE_URI` isn't set, the site and the account area open on one domain
- `SITE_ZONES` — more addresses of the same site, each with a key, separated by commas: `SITE_ZONES=en=https://en.example.com`. Visitors get the site and the account area there, the admin panel opens only on `DEFAULT_URI`. Someone who has signed up on such an address gets emails with its links. Give the address a language, a name and a logo of its own on its tab in "Settings". Each address also has its own pages and menu, on its tab in the "Site" section, and a new page can start as a copy of a page of the main site. When the languages differ, the header of the site shows a link to the same page in the other language
- `SYMFONY_TRUSTED_HOSTS` — other domains the site should open on, as regular expressions separated by commas: `'^old\.example\.com$'`. The domains of `DEFAULT_URI`, `SITE_URI` and `SITE_ZONES` are already allowed, on any other a visitor gets error 400. A domain the web server itself redirects from doesn't need to be listed
- `SESSION_DSN` — the address of Valkey or Redis for sessions, such as `redis://127.0.0.1:6379`. Without it sessions are stored in files
- `GEOIP_CITY_DB` — the path to the GeoLite2-City database, such as `/usr/share/GeoIP/GeoLite2-City.mmdb`. Without it the sign-in city isn't shown
- `FILES_DIR` — the directory for the files the site creates. The default is `var/files/<environment>`

## Web server

The document root is `public/`. Apache takes the rest from `public/.htaccess`, for that turn on `mod_rewrite` and set `AllowOverride All` for this directory: without them the pages of the site answer with error 404. nginx needs these lines in the `server` block, with the path to the site and the PHP-FPM socket of your own:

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

After every commit and `git pull` the site updates by itself: a hook builds the new version of the site in a separate directory, changes the database tables and turns the new version on. If the site isn't under git, run `vendor/bin/adzercms-refresh` after every change, this command does the same.

### Update the engine

1. Update the package versions in `composer.lock` without installing them yet:

   ```sh
   composer update --no-install
   ```

2. Commit the change, or run `vendor/bin/adzercms-refresh` if there is no git:

   ```sh
   git commit -m 'Engine update' composer.json composer.lock
   ```

While the new version is being built, the site works as usual. Then the site closes for a short while: the hook moves the files and changes the database tables. Visitors see error 503 during that time.

If the new version fails to build or to pass the tests, the previous one goes on working. If an error happens later, while files are moved or migrations run, the hook brings the previous version back, but the tables that migrations have already changed stay changed. Your commit stays in git: fix the error and commit the fix.

### Check updates with tests

If the site has its own modules in `modules/` or test suites in `phpunit.dist.xml`, the hook runs all the tests and `vendor/bin/adzercms-check` on the new version before it updates packages. If at least one check fails, the site stays on the previous version.

Create a separate empty database for the tests and set it in `.env.test.local`:

```dotenv
DATABASE_URL="postgresql://adzercms:password@127.0.0.1:5432/adzercms_test?serverVersion=17.6&charset=utf8"
```

To make the tests faster, allow the database user to create databases. Several test suites then run at the same time, each with a database of its own: `adzercms_test_1`, `adzercms_test_2` and so on. The hook decides how many suites to run at once by the number of processors and free memory. You can set another number in the `ADZERCMS_LANES` environment variable.

If you fix packages of other authors with patches through `cweagans/composer-patches`, the hook checks and installs a change of `patches.lock.json` the same way as a package update.

### Set up the hooks

- `git config core.hooksPath .githooks` turns the hooks on. If the site is in a subdirectory of the repository, use `<subdirectory>/.githooks`
- `git config adzercms.php /usr/bin/php8.4` sets the PHP that runs the hooks and the scripts in `bin/`. If there is a `PHP_BINARY` environment variable, the PHP from the variable is used. If neither is set, the `php` command is run
- The `pre-commit` hook rejects PHP with style errors, a migration that breaks the rules, a broken template or translation file and a secret in `.env`
- In a copy of the repository without `.env.local`, such as a developer's computer, the hook updates nothing. Run `composer install` there before the first commit: `pre-commit` runs its checks from `vendor/` and rejects the commit without them
- To [install modules from the admin panel](modules.md#install-a-module), you need git 2.36 or later: after installing a module the site makes a commit by itself

### Deploy a commit with a script

If a script puts new versions on the server, run two commands in it instead of `git pull`:

```sh
git fetch
vendor/bin/adzercms-refresh --revision origin/main
```

The second command moves the branch to the last commit of `origin/main` and updates the site. Uncommitted changes in the site directory are kept. If the site can't be updated, the branch goes back to the previous commit and the site to the previous version. With `git pull`, the branch would stay on the new commit after such an error.

You can add to the command:

- `--unchecked` — don't run the tests. Use it if the commit has already been checked in CI
- `-- <command>` — run your command when the new version is already on but the site is still closed to visitors. If the command fails, the site goes back to the previous version
- `--set 'NAME=VALUE ...'` — update several sites that work from one directory but have different modules and databases. Repeat `--set` for each site and list the environment variables of that site
- `--ahead 'NAME=VALUE ...'` — the same for a site without visitors, such as a demo. The tables of such a site are changed in advance, so the other sites are closed for less time

## Scheduler

The scheduler sends delayed notifications, checks payments, installs modules from the admin panel and runs other jobs on time. Add this line to the crontab of the owner of the site files, `/path` is the site directory:

```crontab
* * * * * /path/bin/php /path/bin/console adzercms:schedule
```

- For a site without git, add the line `PHP_BINARY=/usr/bin/php8.4` at the top of the crontab
- To install modules from the admin panel, the `PATH` of the crontab has to include `composer` and `rsync`
- Job times follow the PHP time zone
- To get messages and errors of the jobs by email, add a line with your address to the crontab: `MAILTO=admin@example.com`
- If you have a monitoring system, it can read the `var/schedule/prod/<job name>` files. A file holds the exit code of the last run, `0` means the job is done. The modification time of the file is the time the job ended

Jobs of the core:

- `adzercms:notices`, every 15 minutes — sends notifications that have waited for the end of quiet hours and checks the mailbox where undelivered emails return. If an email has come back, the site marks that the notification wasn't delivered and the email address doesn't work
- `adzercms:indexnow`, every 10 minutes — once indexing is on, tells search engines through IndexNow which pages have changed
- `adzercms:sweep`, daily at 4:15 — removes old records of notices, changes and sign-ins, old confirmations, files a visitor has uploaded but not sent with the form, and unneeded cache. If a user changes their email address by password, the new address doesn't work at once: this job turns it on after a delay
- `adzercms:modules`, every minute — installs, updates and removes modules as told in the admin panel, and refreshes the extension catalog once a day

Jobs of the modules, if the modules are enabled:

- `adzercms:payments`, every 5 minutes — checks the status of unfinished payments with the payment service, cancels stale ones, returns the money of refunded ones and sends closing receipts
- `adzercms:shop`, every 5 minutes — cancels orders past their term of payment
- `adzercms:shop:popularity`, daily at 3:30 — counts how much of each product has been sold and marks the popular ones
- `adzercms:bank`, every 10 minutes — reads the bank statement and marks invoices as paid
- `adzercms:invoices`, daily at 3:10 — cancels invoices past their term of payment
- `adzercms:mailing`, every minute — sends the queued mailings outside quiet hours
- `adzercms:posts`, every minute — sends posts about new products to [your channels](../packages/posts/docs/guide.md)
- `adzercms:mobile`, every 15 minutes — stops sending push notifications to devices where the app has been removed
- `adzercms:support`, daily at 3:10 — closes tickets the user hasn't answered for a long time
- `adzercms:pages`, daily at 4:40 — removes pictures no page uses any more
- `adzercms:builder-projects`, daily at 4:50 — removes unneeded pictures of builder projects and cancels the transfer of a project to another user if that user hasn't accepted the project in time
- `adzercms:extensions`, daily at 3:20 — refreshes package descriptions in the extension catalog from their Composer repositories
- `adzercms:opotopo`, hourly at minute 30 — exports products to [OPOTOPO](modules.md#sell-on-opotopo). Run by hand, `--full` sends all products instead of only the changed ones, `--catalog <name>` sends the products of one catalog
- `adzercms:opotopo-changes`, every minute — sends to OPOTOPO the products of the shop changed since the last run
- `adzercms:opotopo-events`, hourly at minute 25 — picks up orders of OPOTOPO that didn't reach the site while it was down

## Real-time page updates

To let open pages show changes without reloading, [enable](modules.md#install-a-module-from-the-console) the `realtime` module and a real-time server module, such as Centrifugo: `MODULES=Realtime`, `HUB_MODULE=Centrifugo`. Write the server address and its keys into `.env.local`:

```dotenv
REALTIME_URL=http://127.0.0.1:8000
REALTIME_WS_PATH=/connection/websocket
REALTIME_TOKEN_SECRET=
REALTIME_API_KEY=
```

- `REALTIME_URL` — the server API address the site sends events to
- `REALTIME_WS_PATH` — the path on the site domain that the web server proxies to the Centrifugo WebSocket. If browsers connect to Centrifugo at another address, write the whole address, such as `wss://live.example.com/connection/websocket`
- `REALTIME_TOKEN_SECRET` — `client.token.hmac_secret_key` from the Centrifugo settings, at least 32 characters. With a shorter key the pages of signed-in users fail with `Provided key is too short`
- `REALTIME_API_KEY` — `http_api.key` from the Centrifugo settings

Take the `channel` section of the Centrifugo settings from [this example](module-development/realtime.md#1-start-the-real-time-server) without changes, and list the addresses of the site in `client.allowed_origins`.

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

Without a delivery module or the token, the app can't subscribe to notifications. How to connect the app and send a notification from a module is in [its own guide](module-development/mobile-app.md).

## Console

- `adzercms:admin <login>` — makes a user an administrator or creates a new one, the password comes through `--stdin`
- `adzercms:setting [key] [value]` — shows and changes settings; secrets come only through `--stdin`
- `adzercms:setting --export` and `adzercms:setting --import` — move settings to another database as JSON. Secrets stay encrypted by `APP_SECRET`, so the other site needs the same key
- `adzercms:cache` — rebuilds the cache and switches the site to it. With `--migrate` it runs database migrations first, with `--prune` it removes old cache builds
- `adzercms:bot:token <module>` — prints the token of an enabled bot. You need the token if a script of yours also sends messages on behalf of this bot
- `adzercms:digest` — with the `support` module, prints the operators' to-do list as JSON
