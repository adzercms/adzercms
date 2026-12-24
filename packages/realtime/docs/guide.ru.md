# Обновление страниц без перезагрузки

[English](guide.md) | Русский

Инструкция по обновлению открытых страниц сайта AdzerCMS: новый заказ появляется в открытом списке заказов через секунду, перезагружать страницу не нужно. Не требуется быть программистом, но нужен доступ к серверу сайта с правами root: на сервере будет работать Centrifugo, бесплатная программа, которая держит связь с открытыми страницами. Хостинг без такого доступа не подойдёт.

Обновления получают только те, кто вошёл на сайт:

- администраторы — заказы, заявки, обращения, переводы на подтверждении, операции расширений и числа в меню
- пользователи в личном кабинете — обращения, баланс и уведомления

Без Centrifugo сайт работает как обычно, изменения видны после перезагрузки страницы.

## Установить Centrifugo

1. В Debian или Ubuntu откройте страницу [последней версии](https://github.com/centrifugal/centrifugo/releases/latest), скопируйте ссылку на файл с окончанием `_amd64.deb`, скачайте файл на сервер и установите:

   ```sh
   curl -LO <ссылка>
   sudo apt install ./centrifugo_*_amd64.deb
   ```

   Для другой системы или процессора ARM установите Centrifugo по [его инструкции](https://centrifugal.dev/docs/getting-started/installation).

2. Создайте два ключа, для этого выполните команду дважды:

   ```sh
   openssl rand -hex 32
   ```

3. Замените содержимое `/etc/centrifugo/config.json`, подставив свои ключи и адрес сайта:

   ```json
   {
     "http_server": {"address": "127.0.0.1"},
     "client": {
       "token": {"hmac_secret_key": "<первый ключ>"},
       "allowed_origins": ["https://example.com"]
     },
     "http_api": {"key": "<второй ключ>"},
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

   Если сайт открывается по нескольким адресам, перечислите в `allowed_origins` все. Раздел `channel` не меняйте: сайт обращается к этим именам.

4. Закройте файл с ключами от других пользователей сервера и перезапустите Centrifugo:

   ```sh
   sudo chown root:centrifugo /etc/centrifugo/config.json
   sudo chmod 640 /etc/centrifugo/config.json
   sudo systemctl restart centrifugo
   systemctl status centrifugo
   ```

   В статусе будет `active (running)`.

## Настроить веб-сервер

Браузеры подключаются к Centrifugo через веб-сервер, по адресу сайта.

Для nginx добавьте эти строки в блок `server` сайта, проверьте настройки командой `sudo nginx -t` и примените командой `sudo systemctl reload nginx`:

```nginx
location = /connection/websocket {
    proxy_pass http://127.0.0.1:8000;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
}
```

Для Apache 2.4.47 или новее включите модули командой `sudo a2enmod proxy proxy_http`, добавьте эту строку в `VirtualHost` сайта и перезапустите Apache командой `sudo systemctl restart apache2`:

```apache
ProxyPass "/connection/websocket" "http://127.0.0.1:8000/connection/websocket" upgrade=websocket
```

## Подключить сайт

1. Откройте в админке раздел «Расширения», найдите «Centrifugo» и нажмите «Установить». Вместе с ним сайт установит «Живые страницы». Установка начнётся в течение минуты, её ход показывает вкладка «Операции».
2. Добавьте четыре строки в файл `.env.local` в каталоге сайта:

   ```dotenv
   REALTIME_URL=http://127.0.0.1:8000
   REALTIME_WS_PATH=/connection/websocket
   REALTIME_TOKEN_SECRET=<первый ключ>
   REALTIME_API_KEY=<второй ключ>
   ```

Если браузеры подключаются к Centrifugo по отдельному адресу, укажите его в `REALTIME_WS_PATH` целиком, например `wss://live.example.com/connection/websocket`.

Изменения в `.env.local` действуют сразу, перезапускать ничего не нужно.

## Проверить

Откройте в админке раздел «Заказы». В приватном окне [оформите пробный заказ](../../shop/docs/guide.ru.md#оформить-пробный-заказ). Заказ сам появится в открытом списке. Поставьте окна рядом: страница на скрытой вкладке обновится, только когда вы на неё вернётесь.

Если магазина на сайте нет, откройте раздел «Обращения» и напишите в поддержку от имени пользователя.

## Если страницы не обновляются

Сначала посмотрите в файл `var/log/prod-<дата>.log` в каталоге сайта. Когда Centrifugo не принимает обновление, сайт пишет туда `Page updates not delivered` и причину:

- `HTTP/1.1 401`. `REALTIME_API_KEY` не совпадает с `http_api.key`
- `unknown channel`. Раздел `channel` в настройках Centrifugo отличается от приведённого выше
- `Failed to connect` или `Idle timeout`. Centrifugo не запущен или работает по другому адресу. Посмотрите `systemctl status centrifugo` и проверьте `REALTIME_URL`

Если такой строки нет, откройте консоль браузера на странице админки:

- Подключение к `/connection/websocket` отклонено с кодом 403. Добавьте адрес сайта в `allowed_origins` и перезапустите Centrifugo
- Подключение отклонено с другим кодом. Веб-сервер не передаёт его в Centrifugo, проверьте строки из раздела [«Настроить веб-сервер»](#настроить-веб-сервер)
- Подключение открывается и сразу закрывается, а `journalctl -u centrifugo` показывает `invalid connection token`. `REALTIME_TOKEN_SECRET` не совпадает с `hmac_secret_key`

Если страницы вошедших пользователей открываются с ошибкой, а в журнале есть `Provided key is too short`, в `REALTIME_TOKEN_SECRET` меньше 32 символов.

Чтобы обновлялись и страницы вашего собственного модуля, передайте [руководство для разработчиков](../../../docs/module-development/realtime.ru.md) тому, кто его пишет.
