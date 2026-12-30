# Installing a site

English | [Русский](installation.ru.md)

Instructions for installing an AdzerCMS site on your own server. You don't have to be a programmer or have other special skills, a domain and a server with Ubuntu 26.04 or Debian 13 that you can access over SSH as `root` are enough.

Run the commands in order. Replace `example.com` with your domain, its A record has to point to the server.

For another system, MySQL or Apache, see [Another server](#another-server) first. To try AdzerCMS without a server, install [a site on your computer](#a-site-on-your-computer).

## Prepare the server

Sign in to the server as `root`.

1. Install the programs:

   ```sh
   apt update
   apt install nginx certbot python3-certbot-nginx postgresql composer git rsync cron php-cli php-fpm php-bcmath php-curl php-gd php-imagick php-intl php-mbstring php-pgsql php-xml php-zip
   ```

2. Set your [time zone](https://www.php.net/manual/en/timezones.php). The site shows the time and runs its jobs by it, without this setting it uses UTC:

   ```sh
   PHP=$(ls /etc/php)
   echo 'date.timezone = Europe/London' | tee /etc/php/$PHP/cli/conf.d/90-my-site.ini /etc/php/$PHP/fpm/conf.d/90-my-site.ini
   ```

3. Create a user and a directory for the site:

   ```sh
   useradd --create-home --shell /bin/bash site
   install -d -o site -g site /var/www/my-site
   ```

4. Create a database. It needs no password: PostgreSQL lets the `site` user in by the name of the user on the server:

   ```sh
   su - postgres -c 'createuser site'
   su - postgres -c 'createdb --owner=site --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und site'
   ```

## Install the site

1. Switch to the `site` user:

   ```sh
   su - site
   ```

2. Download the site:

   ```sh
   composer create-project adzercms/skeleton /var/www/my-site --stability=dev
   cd /var/www/my-site
   ```

3. Write the settings of the site into `.env.local`:

   ```sh
   cat > .env.local <<END
   APP_SECRET=$(openssl rand -hex 32)
   DEFAULT_URI=https://example.com
   DATABASE_URL="postgresql://site@localhost/site?host=/run/postgresql&charset=utf8"
   END
   chmod 600 .env.local
   ```

   The site encrypts passwords and keys of services in the database with `APP_SECRET`. They can't be read without it, so keep a copy of the file.

4. Put the site under git. The first commit builds the site and creates its tables in the database:

   ```sh
   git init
   git config core.hooksPath .githooks
   git config user.name 'My site'
   git config user.email admin@example.com
   git add -A
   git commit -m 'New site'
   ```

   The site is built if the output has the line `instance on build` with a number.

5. Choose a password for the administrator, at least 8 characters. Run the command, type the password and press Enter, the password doesn't appear on the screen:

   ```sh
   read -rs PASSWORD
   ```

6. Create the administrator with your own email, you will sign in with it:

   ```sh
   printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
   ```

7. Turn on the scheduler. It sends delayed notifications, installs modules and does other [jobs](maintenance.md#scheduler):

   ```sh
   echo '* * * * * /var/www/my-site/bin/php /var/www/my-site/bin/console adzercms:schedule' | crontab -
   ```

8. Go back to `root`:

   ```sh
   exit
   ```

## Open the site to visitors

1. Set up PHP. The site accepts attachments up to 10 MB, while PHP without these settings takes files up to 2 MB:

   ```sh
   PHP=$(ls /etc/php)
   cat > /etc/php/$PHP/fpm/pool.d/my-site.conf <<END
   [my-site]
   user = site
   group = site
   listen = /run/php/my-site.sock
   listen.owner = www-data
   listen.group = www-data
   pm = ondemand
   pm.max_children = 10
   php_admin_value[upload_max_filesize] = 10M
   php_admin_value[post_max_size] = 16M
   END
   ```

2. Forbid PHP to change the code of the site, so that nobody can replace it through a vulnerability:

   ```sh
   mkdir -p /etc/systemd/system/php$PHP-fpm.service.d
   cat > /etc/systemd/system/php$PHP-fpm.service.d/my-site.conf <<END
   [Service]
   ReadOnlyPaths=/var/www/my-site
   ReadWritePaths=/var/www/my-site/var/cache /var/www/my-site/var/files /var/www/my-site/var/lock /var/www/my-site/var/log /var/www/my-site/var/share
   END
   systemctl daemon-reload
   systemctl restart php$PHP-fpm
   ```

3. Set up nginx, write your domain in `server_name`:

   ```sh
   cat > /etc/nginx/sites-available/my-site <<'END'
   server {
       listen 80;
       listen [::]:80;
       server_name example.com;

       root /var/www/my-site/public;
       client_max_body_size 16m;

       location / {
           try_files $uri /index.php$is_args$args;
       }

       location ~ ^/index\.php(/|$) {
           internal;
           fastcgi_pass unix:/run/php/my-site.sock;
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
       }
   }
   END
   ln -s /etc/nginx/sites-available/my-site /etc/nginx/sites-enabled/
   systemctl reload nginx
   ```

4. Turn on HTTPS:

   ```sh
   certbot --nginx -d example.com
   ```

   Certbot asks for your email and for your consent to its terms. It renews the certificate by itself.

## First settings

Sign in at `https://example.com/login` and open the admin panel, `https://example.com/admin`. In "Settings":

1. "Branding" — enter the name of the site and upload the logo.
2. "Mail and notices" → "Mail server" — enter the outgoing mail server, its port, the sender address, the login and the password. Your mail service provides them. Without them the site sends no emails, and a customer can't recover a forgotten password by email.
3. "General" → "Site language" — choose the language. Without a choice each visitor sees the language of their browser.
4. "General" → "Search engine indexing" — turn it on when the site is ready. Until then the site asks search engines not to visit it.

The site is installed. While it has no home page, `https://example.com` opens the customer account area. What to do next:

- [Build the home page and other pages](../packages/pages/docs/guide.md)
- [Install modules](modules.md): requests from clients, mailings and others
- [Start an online shop](../packages/shop/docs/guide.md)
- [Make backups and update the site](maintenance.md)

You create accounts of customers in the "Users" section. For customers to sign up themselves, turn on "Users sign up themselves" in "Settings" → "General".

## If something doesn't work

- The output of the first commit has an error and no line `instance on build`. Fix what the error names and run `vendor/bin/adzercms-refresh`, a second commit isn't needed
- Certbot refuses to issue a certificate. The A record of the domain doesn't point to the server yet, new records take up to a day to spread
- Error 400. The domain in the browser differs from `DEFAULT_URI` in `.env.local`. Correct the setting, it works at once
- Error 502. PHP doesn't run, `systemctl status 'php*-fpm'` shows why
- Error 500. The reason is in the last lines of `var/log/prod-<date>.log`
- The site shows wrong time. Check the time zone in `/etc/php`, then run `systemctl restart 'php*-fpm'`

## Extra settings

Add these lines to `.env.local` if you need them:

- `SITE_URI` — the address of the site when the customer account area opens on another domain: the site is `SITE_URI=https://example.com`, the account area and the admin panel are `DEFAULT_URI=https://my.example.com`
- `SITE_ZONES` — more addresses of the same site, such as an English version: `SITE_ZONES=en=https://en.example.com`. Several addresses are separated by commas, `en` is a key you make up. Each address gets a tab of its own in "Settings" for its language, name and logo, and in the "Site" section for its pages and menu. Links in the header lead to the same page in another language. The admin panel opens only on `DEFAULT_URI`
- `SYMFONY_TRUSTED_HOSTS` — other domains the site should open on, as regular expressions separated by commas: `'^old\.example\.com$'`. The domains from `DEFAULT_URI`, `SITE_URI` and `SITE_ZONES` already work, any other shows error 400. A domain that nginx redirects to the site doesn't need to be listed
- `SESSION_DSN` — the address of Valkey or Redis to keep sessions there and not in files: `redis://127.0.0.1:6379`
- `GEOIP_CITY_DB` — the path to the [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data) database, `/usr/share/GeoIP/GeoLite2-City.mmdb`. With it a user sees the city each sign-in came from
- `FILES_DIR` — another directory for uploaded files instead of `var/files/prod`. Add it to `ReadWritePaths` too
- `REALTIME_URL`, `REALTIME_WS_PATH`, `REALTIME_TOKEN_SECRET` and `REALTIME_API_KEY` — the address and the keys of Centrifugo, with it [open pages update without reloading](../packages/realtime/docs/guide.md)

Point the domains from `SITE_URI`, `SITE_ZONES` and `SYMFONY_TRUSTED_HOSTS` to the server, add them to `server_name` and run `certbot --nginx` with all of them: `-d example.com -d en.example.com`.

## Another server

Another Linux system will do if it has everything from the [requirements](../README.md#requirements). PHP and the scheduler have to run as the owner of the site files.

MariaDB instead of PostgreSQL:

1. Install `mariadb-server` and `php-mysql` instead of `postgresql` and `php-pgsql`.
2. Create the database:

   ```sh
   mariadb -e 'create user site@localhost identified via unix_socket; create database site character set utf8mb4; grant all on site.* to site@localhost'
   ```

3. Write this address into `.env.local`:

   ```dotenv
   DATABASE_URL="mysql://site@localhost/site?unix_socket=/run/mysqld/mysqld.sock&charset=utf8mb4"
   ```

The address of a database on another server has a login and a password: `postgresql://user:password@db.example.com:5432/site?charset=utf8` or `mysql://user:password@db.example.com:3306/site?charset=utf8mb4`.

Apache instead of nginx:

1. Install `apache2` and `python3-certbot-apache` instead of `nginx` and `python3-certbot-nginx`.
2. Set up Apache, write your domain in `ServerName`:

   ```sh
   cat > /etc/apache2/sites-available/my-site.conf <<'END'
   <VirtualHost *:80>
       ServerName example.com
       DocumentRoot /var/www/my-site/public
       <Directory /var/www/my-site/public>
           AllowOverride All
           Require all granted
       </Directory>
       <FilesMatch "\.php$">
           SetHandler "proxy:unix:/run/php/my-site.sock|fcgi://localhost"
       </FilesMatch>
   </VirtualHost>
   END
   a2enmod proxy_fcgi rewrite
   a2ensite my-site
   systemctl restart apache2
   certbot --apache -d example.com
   ```

If all pages except the home page show error 404, Apache doesn't read `public/.htaccess`: check `AllowOverride All` and `mod_rewrite`.

## A site on your computer

A site for development needs neither a domain nor a web server.

1. Install the programs on your Linux computer:

   ```sh
   sudo apt install postgresql composer git rsync php-cli php-bcmath php-curl php-gd php-imagick php-intl php-mbstring php-pgsql php-xml php-zip
   ```

2. Create a database:

   ```sh
   sudo -u postgres createuser --createdb $USER
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und my-site
   ```

3. Download the site and write its settings:

   ```sh
   composer create-project adzercms/skeleton my-site --stability=dev
   cd my-site
   cat > .env.local <<END
   APP_SECRET=$(openssl rand -hex 32)
   DEFAULT_URI=http://127.0.0.1:8080
   DATABASE_URL="postgresql://$USER@localhost/my-site?host=/run/postgresql&charset=utf8"
   END
   ```

4. Put the site under git and create the administrator, steps 4–6 of [Install the site](#install-the-site).
5. Start the site and open `http://127.0.0.1:8080/login`:

   ```sh
   vendor/bin/adzercms-serve 127.0.0.1:8080
   ```

The site works until you press Ctrl+C.
