# Установка сайта

[English](installation.md) | Русский

Инструкция по установке сайта AdzerCMS на свой сервер. Не требуется быть программистом или обладать другими особыми навыками, достаточно домена и сервера с Ubuntu 26.04 или Debian 13, на который вы можете зайти по SSH под `root`.

Вводите команды по порядку. Вместо `example.com` подставляйте свой домен, его запись A должна указывать на сервер.

Если у вас другая система, MySQL или Apache, сначала прочитайте раздел [«Другой сервер»](#другой-сервер). Чтобы попробовать AdzerCMS без сервера, поставьте [сайт на своём компьютере](#сайт-на-своём-компьютере).

## Подготовить сервер

Зайдите на сервер под `root`.

1. Установите программы:

   ```sh
   apt update
   apt install nginx certbot python3-certbot-nginx postgresql composer git rsync cron php-cli php-fpm php-bcmath php-curl php-gd php-imagick php-intl php-mbstring php-pgsql php-xml php-zip
   ```

2. Задайте свой [часовой пояс](https://www.php.net/manual/ru/timezones.php). По нему сайт показывает время и выполняет задания, без этой настройки он берёт UTC:

   ```sh
   PHP=$(ls /etc/php)
   echo 'date.timezone = Europe/Moscow' | tee /etc/php/$PHP/cli/conf.d/90-my-site.ini /etc/php/$PHP/fpm/conf.d/90-my-site.ini
   ```

3. Создайте пользователя и каталог для сайта:

   ```sh
   useradd --create-home --shell /bin/bash site
   install -d -o site -g site /var/www/my-site
   ```

4. Создайте базу данных. Пароль ей не нужен: PostgreSQL пускает пользователя `site` по его имени на сервере:

   ```sh
   su - postgres -c 'createuser site'
   su - postgres -c 'createdb --owner=site --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und site'
   ```

## Установить сайт

1. Перейдите в пользователя `site`:

   ```sh
   su - site
   ```

2. Скачайте сайт:

   ```sh
   composer create-project adzercms/skeleton /var/www/my-site --stability=dev
   cd /var/www/my-site
   ```

3. Запишите настройки сайта в `.env.local`:

   ```sh
   cat > .env.local <<END
   APP_SECRET=$(openssl rand -hex 32)
   DEFAULT_URI=https://example.com
   DATABASE_URL="postgresql://site@localhost/site?host=/run/postgresql&charset=utf8"
   END
   chmod 600 .env.local
   ```

   Ключом `APP_SECRET` сайт шифрует в базе пароли и ключи сервисов. Без него их не прочитать, поэтому сохраните копию файла.

4. Положите сайт в git. Первый коммит соберёт сайт и создаст таблицы в базе:

   ```sh
   git init
   git config core.hooksPath .githooks
   git config user.name 'My site'
   git config user.email admin@example.com
   git add -A
   git commit -m 'New site'
   ```

   Сайт собран, если в выводе есть строка `instance on build` с номером.

5. Придумайте пароль администратора, не короче 8 символов. Введите команду, затем пароль и нажмите Enter, на экране пароль не появится:

   ```sh
   read -rs PASSWORD
   ```

6. Создайте администратора со своей почтой, с ней вы будете входить на сайт:

   ```sh
   printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
   ```

7. Включите планировщик. Он отправляет отложенные уведомления, устанавливает модули и выполняет другие [задания](maintenance.ru.md#планировщик):

   ```sh
   echo '* * * * * /var/www/my-site/bin/php /var/www/my-site/bin/console adzercms:schedule' | crontab -
   ```

8. Вернитесь в `root`:

   ```sh
   exit
   ```

## Открыть сайт посетителям

1. Настройте PHP. Сайт принимает вложения до 10 МБ, а PHP без этих настроек — файлы до 2 МБ:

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

2. Запретите PHP менять код сайта, чтобы его нельзя было подменить через уязвимость:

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

3. Настройте nginx, в `server_name` впишите свой домен:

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

4. Включите HTTPS:

   ```sh
   certbot --nginx -d example.com
   ```

   Certbot спросит вашу почту и согласие с условиями. Продлевать сертификат он будет сам.

## Первые настройки

Войдите на `https://example.com/login` и откройте админку, `https://example.com/admin`. В разделе «Настройки»:

1. «Фирменный стиль» — введите название сайта и загрузите логотип.
2. «Почта и уведомления» → «Почтовый сервер» — введите сервер исходящей почты, порт, адрес отправителя, логин и пароль. Их даёт ваша почтовая служба. Без них сайт не отправляет письма, и клиент не восстановит забытый пароль по почте.
3. «Общие» → «Язык сайта» — выберите язык. Пока он не выбран, каждый посетитель видит сайт на языке своего браузера.
4. «Общие» → «Индексация поисковиками» — включите, когда сайт готов. До этого сайт просит поисковики на него не заходить.

Сайт установлен. Пока у него нет главной страницы, `https://example.com` открывает личный кабинет. Что делать дальше:

- [Собрать главную и другие страницы](../packages/pages/docs/guide.ru.md)
- [Установить модули](modules.ru.md): заявки, рассылки и другие
- [Запустить интернет-магазин](../packages/shop/docs/guide.ru.md)
- [Делать резервные копии и обновлять сайт](maintenance.ru.md)

Аккаунты клиентов вы создаёте в разделе «Пользователи». Чтобы клиенты регистрировались сами, включите «Регистрация пользователей» в «Настройки» → «Общие».

## Если что-то не работает

- В выводе первого коммита ошибка, а строки `instance on build` нет. Исправьте то, что названо в ошибке, и запустите `vendor/bin/adzercms-refresh`, второй коммит не нужен
- Certbot не выдаёт сертификат. Запись A домена ещё не указывает на сервер, новые записи расходятся до суток
- Ошибка 400. Домен в браузере не совпадает с `DEFAULT_URI` в `.env.local`. Исправьте настройку, она действует сразу
- Ошибка 502. Не работает PHP, причину покажет `systemctl status 'php*-fpm'`
- Ошибка 500. Причина — в последних строках `var/log/prod-<дата>.log`
- Сайт показывает неверное время. Проверьте часовой пояс в `/etc/php` и запустите `systemctl restart 'php*-fpm'`

## Дополнительные настройки

Добавьте эти строки в `.env.local`, если они нужны:

- `SITE_URI` — адрес сайта, когда личный кабинет открывается на другом домене: сайт — `SITE_URI=https://example.com`, кабинет и админка — `DEFAULT_URI=https://my.example.com`
- `SITE_ZONES` — дополнительные адреса того же сайта, например английская версия: `SITE_ZONES=en=https://en.example.com`. Несколько адресов пишутся через запятую, ключ `en` вы придумываете сами. У каждого адреса появится своя вкладка в «Настройках» — для языка, названия и логотипа, и в разделе «Сайт» — для страниц и меню. Ссылки в шапке ведут на ту же страницу на другом языке. Админка открывается только на `DEFAULT_URI`
- `SYMFONY_TRUSTED_HOSTS` — другие домены, на которых должен открываться сайт, регулярными выражениями через запятую: `'^old\.example\.com$'`. Домены из `DEFAULT_URI`, `SITE_URI` и `SITE_ZONES` уже работают, на остальных будет ошибка 400. Домен, с которого nginx переадресует на сайт, указывать не нужно
- `SESSION_DSN` — адрес Valkey или Redis, чтобы хранить сессии там, а не в файлах: `redis://127.0.0.1:6379`
- `GEOIP_CITY_DB` — путь к базе [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data), `/usr/share/GeoIP/GeoLite2-City.mmdb`. С ней пользователь видит, из какого города входили в его аккаунт
- `FILES_DIR` — другой каталог для загруженных файлов вместо `var/files/prod`. Добавьте его и в `ReadWritePaths`
- `REALTIME_URL`, `REALTIME_WS_PATH`, `REALTIME_TOKEN_SECRET` и `REALTIME_API_KEY` — адрес и ключи Centrifugo, с ним [открытые страницы обновляются без перезагрузки](../packages/realtime/docs/guide.ru.md)

Домены из `SITE_URI`, `SITE_ZONES` и `SYMFONY_TRUSTED_HOSTS` направьте на сервер, допишите в `server_name` и запустите `certbot --nginx` со всеми сразу: `-d example.com -d en.example.com`.

## Другой сервер

Подойдёт и другая система Linux, если в ней есть всё из [требований](../README.ru.md#требования). PHP и планировщик должны работать от имени владельца файлов сайта.

MariaDB вместо PostgreSQL:

1. Вместо `postgresql` и `php-pgsql` установите `mariadb-server` и `php-mysql`.
2. Создайте базу данных:

   ```sh
   mariadb -e 'create user site@localhost identified via unix_socket; create database site character set utf8mb4; grant all on site.* to site@localhost'
   ```

3. Запишите в `.env.local` такой адрес:

   ```dotenv
   DATABASE_URL="mysql://site@localhost/site?unix_socket=/run/mysqld/mysqld.sock&charset=utf8mb4"
   ```

В адресе базы на другом сервере есть логин и пароль: `postgresql://user:password@db.example.com:5432/site?charset=utf8` или `mysql://user:password@db.example.com:3306/site?charset=utf8mb4`.

Apache вместо nginx:

1. Вместо `nginx` и `python3-certbot-nginx` установите `apache2` и `python3-certbot-apache`.
2. Настройте Apache, в `ServerName` впишите свой домен:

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

Если все страницы, кроме главной, показывают ошибку 404, Apache не читает `public/.htaccess`: проверьте `AllowOverride All` и `mod_rewrite`.

## Сайт на своём компьютере

Сайту для разработки не нужны ни домен, ни веб-сервер.

1. Установите программы на компьютер с Linux:

   ```sh
   sudo apt install postgresql composer git rsync php-cli php-bcmath php-curl php-gd php-imagick php-intl php-mbstring php-pgsql php-xml php-zip
   ```

2. Создайте базу данных:

   ```sh
   sudo -u postgres createuser --createdb $USER
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und my-site
   ```

3. Скачайте сайт и запишите его настройки:

   ```sh
   composer create-project adzercms/skeleton my-site --stability=dev
   cd my-site
   cat > .env.local <<END
   APP_SECRET=$(openssl rand -hex 32)
   DEFAULT_URI=http://127.0.0.1:8080
   DATABASE_URL="postgresql://$USER@localhost/my-site?host=/run/postgresql&charset=utf8"
   END
   ```

4. Положите сайт в git и создайте администратора — шаги 4–6 раздела [«Установить сайт»](#установить-сайт).
5. Запустите сайт и откройте `http://127.0.0.1:8080/login`:

   ```sh
   vendor/bin/adzercms-serve 127.0.0.1:8080
   ```

Сайт работает, пока вы не нажмёте Ctrl+C.
