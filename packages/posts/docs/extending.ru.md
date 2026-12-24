# Посты из своего модуля и свои каналы

[English](extending.md) | Русский

Эта страница для автора модуля. С ней записи вашего модуля будут выходить постами в каналах владельца, или владелец сможет публиковать там, куда сайт пока не умеет. Сначала создайте модуль по руководству [Как написать свой модуль](../../../docs/module-development.ru.md).

## Публиковать записи своего модуля

Допустим, модуль хранит выполненные работы, и новая работа должна выйти в каналах.

1. Добавьте `adzercms/posts` в `require` файла `composer.json` модуля. Если модуль должен работать и без него, добавьте пакет в `suggest`, а класс из следующего шага регистрируйте, только когда `interface_exists(PostSource::class)` возвращает `true`.

2. Напишите службу с интерфейсом `AdzerCMS\Posts\PostSource`:

   ```php
   final readonly class WorkPosts implements PostSource
   {
       public function __construct(private WorkRepository $works, private UrlGeneratorInterface $router)
       {
       }

       public function key(): string
       {
           return 'works';
       }

       public function post(string $record): ?Post
       {
           $work = $this->works->find((int) $record);

           return null === $work ? null : new Post(
               $work->getName(),
               $work->getDescription(),
               $this->router->generate('work', ['id' => $work->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
               photos: $work->photoPaths(),
               video: $work->videoPath(),
           );
       }
   }
   ```

   `photos` и `video` — пути к файлам на сервере. Сайт вызывает `post()`, когда отправляет пост, а не когда владелец сохраняет запись, поэтому в посте будет последний текст. Если к этому времени запись удалили, верните `null`, и сайт снимет пост.

3. Покажите отметку в форме новой записи. Каналы передайте в шаблон из `AdzerCMS\Posts\Publications`:

   ```twig
   {% if channels %}{% include '@Posts/_mark.html.twig' with {channels: channels, on: true} only %}{% endif %}
   ```

   `channels` — это результат `Publications::channels()`. Пока у владельца нет подключённых каналов, массив пуст.

   Если владелец может опубликовать запись и позже, с её страницы, возьмите каналы из `Publications::unpublished($source, $record)`: в этом массиве нет каналов, в которые запись уже отправлена. Если имена полей вашей формы начинаются с общей приставки, передайте полное имя отметки в `name`, например `works[mark]`.

4. Когда запись сохранена, а отметка включена, вызовите `submit()`:

   ```php
   if ('1' === $request->request->getString(Publications::MARK)) {
       $this->publications->submit($this->posts, (string) $work->getId());
   }
   ```

   Пост выйдет в течение минуты. Если вызвать `submit()` для той же записи ещё раз, второго поста не будет.

## Добавить канал

Канал — это модуль вида `post`.

1. В `composer.json` модуля добавьте `adzercms/posts` в `require` и `adzercms/post-implementation` в `provide`.
2. Верните `PostKind::Channel` из метода `kind()` бандла. Владелец подключит модуль в переменной `POST_MODULES`.
3. Напишите службу с интерфейсом `AdzerCMS\Posts\PostChannel`:

   - `credentials()` возвращает настройки канала, например ключ доступа. Если обязательная настройка пуста, канал выключен
   - `name()` возвращает название для отметки в форме и для раздела «Публикации»
   - `publish($credentials, $post, $key)` отправляет пост и возвращает его адрес или `null`, если канал адреса не даёт

В методе `publish()`:

- `$post->message(4096)` возвращает название, текст и ссылку в пределах длины, которую вы укажете. Текст обрезается по слову, название и ссылка остаются целыми
- `$post->media(10, ['video/mp4' => 'mp4'], 50_000_000)` возвращает открытые файлы: до десяти фото в JPEG и видео. Видео не попадёт в ответ, если его типа нет в списке или оно больше указанного числа байтов
- `$key` одинаков у всех попыток отправить один пост. Передайте его каналу, если канал умеет узнавать по ключу повторный запрос
- Если канал не принял пост, бросьте `PostFailed` с причиной для владельца. С `again: true` сайт повторит попытку через 1, 2, 4 и 8 минут. Не указывайте `again`, если пост мог уже выйти, например когда соединение оборвалось: иначе в канале может появиться два поста

Если это канал мессенджера, у которого уже есть модуль бота, наследуйте `AdzerCMS\Posts\BotPostChannel`, как это сделано в `packages/telegram-channel`. Бот должен поддерживать интерфейс `AdzerCMS\Contracts\Notice\BotPosts`: `channel()` узнаёт адрес канала, `post()` отправляет пост. Если мессенджер отказал, `post()` бросает `BotFailed`: с `again: true` сайт повторит попытку, с `silent: true` попросит владельца сначала посмотреть в канал, потому что мессенджер не ответил и пост там уже может быть.
