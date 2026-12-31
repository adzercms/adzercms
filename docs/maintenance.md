# Maintaining a site

English | [Русский](maintenance.ru.md)

Instructions for updating, backing up and maintaining an AdzerCMS site that is [already installed](installation.md). You don't have to be a programmer or have other special skills, SSH access to the server is enough.

Run the commands as the owner of the site files, in the directory of the site. If you followed the installation instructions, they are:

```sh
su - site
cd /var/www/my-site
```

## Update the site

The easiest way is the admin panel: open "Extensions" and press "Update" in the row of a module. All AdzerCMS packages update together.

To update the other libraries of the site too, use the console:

```sh
composer update --no-install
git commit -m 'Update' composer.json composer.lock
```

The commit builds the new version next to the working one. The site is updated if the output has the line `instance on build` with a number.

While the build runs, the site works as usual. Then it closes for a few seconds, visitors see error 503.

## Change the site

Changes in the files of the site, such as templates, the configuration and your own modules in `modules/`, start working after a commit or `git pull`:

```sh
git add -A
git commit -m 'What has changed'
```

Changes in `.env.local` work at once. Only after a change of the lists of modules in this file run `vendor/bin/adzercms-refresh`.

If the site isn't under git, run `vendor/bin/adzercms-refresh` after every change and update instead of a commit.

## If the site hasn't updated

The output of the commit has an error and no line `instance on build`. The previous version of the site goes on working, but the commit stays in git. Fix the error and commit the fix, or undo the commit:

```sh
git revert HEAD
```

If the error happened while the tables of the database were being changed, the previous version comes back, but the tables that have already changed stay changed.

## Make a backup

1. Save the database and the files of the site into the `backup` directory:

   ```sh
   umask 077
   mkdir -p ~/backup
   pg_dump --format=custom --file="$HOME/backup/site.dump" site
   tar -czf ~/backup/site.tar.gz --exclude=./vendor --exclude=./assets/vendor --exclude=./public/assets --exclude=./var/build --exclude=./var/cache .
   ```

   For MariaDB, use `mariadb-dump site > ~/backup/site.sql` instead of `pg_dump`.

2. Copy the directory to another computer, run this command there:

   ```sh
   scp -r root@example.com:/home/site/backup .
   ```

The copy contains `.env.local` with the key to the secrets of the site, so don't give it to anyone.

## Restore the site or move it to another server

1. Follow [Prepare the server](installation.md#prepare-the-server) on the new server.
2. Copy the `backup` directory there and give it to the `site` user:

   ```sh
   scp -r backup root@example.com:/home/site/
   ssh root@example.com chown -R site:site /home/site/backup
   ```

3. Restore the site on the server as the `site` user:

   ```sh
   su - site
   ```

   ```sh
   tar -xzf ~/backup/site.tar.gz -C /var/www/my-site
   cd /var/www/my-site
   pg_restore --no-owner --dbname=site ~/backup/site.dump
   composer install
   vendor/bin/adzercms-refresh
   ```

   For MariaDB, use `mariadb site < ~/backup/site.sql` instead of `pg_restore`.

4. Turn on the scheduler, step 7 of [Install the site](installation.md#install-the-site), and follow [Open the site to visitors](installation.md#open-the-site-to-visitors).

If the site has a new domain, change `DEFAULT_URI` in `.env.local`.

## Scheduler

The scheduler runs the jobs of the site: every minute it starts those whose time has come, by the [time zone](installation.md#prepare-the-server) of PHP.

If modules aren't installed, notifications don't arrive or unpaid orders aren't cancelled, check the scheduler:

1. `crontab -l` should show a line with `adzercms:schedule`. If there is no such line, add it as in step 7 of [Install the site](installation.md#install-the-site).
2. `head var/schedule/prod/*` shows the result of the last run of each job: `0` means the job is done, another number means an error. The time of the file is the time the job ended.
3. `bin/console` with the name of the job runs it by hand and shows the error: `bin/console adzercms:notices`.

To get errors of the jobs by email, add the line `MAILTO=admin@example.com` at the top of the crontab with `crontab -e`. It needs a mail program on the server, such as Postfix.

| Job | When | What it does |
|---|---|---|
| `adzercms:modules` | every minute | installs, updates and removes modules as told in the admin panel, refreshes the extension catalog once a day |
| `adzercms:notices` | every 15 minutes | sends notifications that have waited for the end of quiet hours, marks emails that have come back as undelivered |
| `adzercms:indexnow` | every 10 minutes | tells search engines which pages have changed, if indexing is on |
| `adzercms:sweep` | daily at 4:15 | removes old records and unneeded files, turns on a new email address of a user after a delay |
| `adzercms:disposable-mail` | daily at 4:50 | updates the list of disposable email services: nobody can sign up with such an address |

Jobs of modules:

| Job | Module | When | What it does |
|---|---|---|---|
| `adzercms:payments` | `payments` | every 5 minutes | checks unfinished payments, returns money of refunds, sends closing receipts |
| `adzercms:shop` | `shop` | every 5 minutes | cancels orders not paid in time |
| `adzercms:shop:popularity` | `shop` | daily at 3:30 | marks popular products by sales |
| `adzercms:bank` | `invoices` | every 10 minutes | reads the bank statement and marks invoices as paid |
| `adzercms:invoices` | `invoices` | daily at 3:10 | cancels invoices not paid in time |
| `adzercms:mailing` | `mailing` | every minute | sends mailings outside quiet hours |
| `adzercms:posts` | `posts` | every minute | sends posts to [your channels](../packages/posts/docs/guide.md) |
| `adzercms:mobile` | `mobile` | every 15 minutes | stops sending push notifications to devices where [the mobile app](../packages/mobile/docs/guide.md) has been removed |
| `adzercms:support` | `support` | daily at 3:10 | closes tickets the user hasn't answered for a long time |
| `adzercms:digest` | `support` | daily at 9:00 | sends administrators the to-do list of the day: tickets without a reply, overdue requests, incoming payments without an invoice, items refused by OPOTOPO |
| `adzercms:pages` | `pages` | daily at 4:40 | removes pictures no page uses |
| `adzercms:builder-projects` | `builder-projects` | daily at 4:50 | removes unneeded pictures of projects, cancels transfers of projects not accepted in time |
| `adzercms:extensions` | `extensions` | daily at 3:20 | refreshes package descriptions in the extension catalog |
| `adzercms:opotopo` | `opotopo` | hourly at minute 30 | exports products to [OPOTOPO](../packages/opotopo/docs/guide.md). By hand: `--full` sends all products, `--catalog <name>` the products of one catalog |
| `adzercms:opotopo-changes` | `opotopo` | every minute | sends the products of the shop that have changed |
| `adzercms:opotopo-events` | `opotopo` | hourly at minute 25 | picks up orders that didn't reach the site while it was down |

## Console commands

- `bin/console adzercms:admin <email> --stdin` — sets a new password for the administrator or creates another one, the password comes in the same way as in steps 5–6 of [Install the site](installation.md#install-the-site)
- `bin/console adzercms:setting` — shows all settings. With a key it shows one, with a key and a value it changes it: `bin/console adzercms:setting brand.title 'My company'`. Passwords and keys come only through stdin, with `--stdin`
- `bin/console adzercms:setting --export > settings.json` and `bin/console adzercms:setting --import < settings.json` — copy the settings to another site. The other site needs the same `APP_SECRET`, otherwise it can't read the passwords and keys
- `bin/console adzercms:bot:token <module>` — prints the token of a bot, if a script of yours sends messages on behalf of the same bot

## Check updates with tests

This section and the next two are for a site with code of its own.

If the site has modules in `modules/` or test suites in `phpunit.dist.xml`, a commit with new package versions first checks the new version: it runs all the tests and `vendor/bin/adzercms-check`. If a check fails, the previous version goes on working.

1. Create an empty database for the tests as `root`:

   ```sh
   su - postgres -c 'createdb --owner=site --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und site_test'
   ```

2. Write its address into `.env.test.local`:

   ```dotenv
   DATABASE_URL="postgresql://site@localhost/site_test?host=/run/postgresql&charset=utf8"
   ```

3. To run several test suites at once, let the user create databases. The site makes a database for each of them, `site_test_1`, `site_test_2` and so on:

   ```sh
   su - postgres -c 'psql -c "alter role site createdb"'
   ```

The number of suites that run at once depends on the processors and the free memory. The `ADZERCMS_LANES` environment variable sets another number.

A change of `patches.lock.json`, if you fix packages of other authors with `cweagans/composer-patches`, is checked in the same way.

## Git hooks

Hooks are the scripts in `.githooks` that git runs at a commit and `git pull`. `git config core.hooksPath .githooks` turns them on, for a site in a subdirectory of the repository it's `<subdirectory>/.githooks`.

- Before a commit a hook checks the files. It doesn't let through PHP with style errors, a migration that breaks the rules, a broken template or translation file and a password or key in `.env`, their place is `.env.local`
- After a commit and `git pull` a hook updates the site. In a copy of the repository without `.env.local`, such as on a developer's computer, it does nothing

In a new copy of the repository run `composer install` before the first commit: the checks are in `vendor/`.

If there are several PHP versions on the server, name the one to use: `git config adzercms.php /usr/bin/php8.4`. The scheduler and the scripts in `bin/` use it too. For a site without git, set the `PHP_BINARY` environment variable, in the crontab as well.

## Deploy with a script

If a script or CI deploys the site, run these commands on the server instead of `git pull`:

```sh
git fetch
vendor/bin/adzercms-refresh --revision origin/main
```

The site updates to the last commit of `origin/main`. If the update fails, both the branch and the site stay on the previous version, while `git pull` would leave the branch on the new commit.

Options of `vendor/bin/adzercms-refresh`:

- `--unchecked` — skip the tests, if CI has already run them
- `-- <command>` — run your command before the site opens to visitors again. If it fails, the site goes back to the previous version
- `--pour <directory>` — try packages of the engine before their release. The site takes `<directory>/core` instead of `vendor/adzercms/core`, and so on for each package in the directory. A released package comes back when you update to its next version
- `--set 'NAME=VALUE ...'` — update several sites that share one directory but have different modules and databases. Repeat `--set` for each site with its environment variables
- `--ahead 'NAME=VALUE ...'` — the same for a site without visitors, such as a demo. Its tables change in advance, and the other sites are closed for less time
