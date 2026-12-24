# Posts from your module and channels of your own

English | [Русский](extending.ru.md)

This page is for the author of a module. After it the records of your module will come out as posts in the channels of the owner, or the owner will be able to publish in a place that the site can't reach yet. Create a module by the [Writing a module](../../../docs/module-development.md) guide first.

## Publish the records of your module

Say your module keeps finished works, and a new work has to come out in the channels.

1. Add `adzercms/posts` to `require` in `composer.json` of your module. If your module has to work without it as well, add the package to `suggest`, and register the class from the next step only when `interface_exists(PostSource::class)` returns `true`.

2. Write a service that implements `AdzerCMS\Posts\PostSource`:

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

   `photos` and `video` are paths to files on the server. The site calls `post()` when it sends the post, not when the owner saves the record, so the post has the latest text. If the record has been deleted by then, return `null`, and the site drops the post.

   A video takes the place of one photo: Telegram gets up to 9 photos and an MP4 video up to 50 MB, MAX gets up to 11 photos and a video up to 250 MB. A post in VK has only the link with the picture of the page. If a video doesn't suit the channel, the post comes out without it.

3. Show the mark in the form of a new record. Pass the channels to the template from `AdzerCMS\Posts\Publications`:

   ```twig
   {% if channels %}{% include '@Posts/_mark.html.twig' with {channels: channels, on: true} only %}{% endif %}
   ```

   `channels` is the result of `Publications::channels()`. The array is empty while the owner has no connected channels.

   If the owner can publish a record later from its page too, take the channels from `Publications::unpublished($source, $record)`: it leaves out the channels that already have this record. If the fields of your form have a common prefix, pass the full name of the mark in `name`, for example `works[mark]`.

4. When the record is saved and the mark is on, call `submit()`:

   ```php
   if ('1' === $request->request->getString(Publications::MARK)) {
       $this->publications->submit($this->posts, (string) $work->getId());
   }
   ```

   The post comes out within a minute. If you call `submit()` for the same record again, no second post appears.

## Add a channel

A channel is a module of the `post` kind.

1. In `composer.json` of the module add `adzercms/posts` to `require` and `adzercms/post-implementation` to `provide`.
2. Return `PostKind::Channel` from `kind()` of the bundle. The owner enables the module in the `POST_MODULES` variable.
3. Write a service that implements `AdzerCMS\Posts\PostChannel`:

   - `credentials()` returns the settings of the channel, such as an access key. If a required one is empty, the channel is off
   - `name()` returns the name for the mark in the form and for the "Publications" section
   - `publish($credentials, $post, $key)` sends the post and returns its address, or `null` if the channel gives no address

In the `publish()` method:

- `$post->message(4096)` gives the title, the text and the link within the limit you name. The text is cut at a word, the title and the link stay whole
- `$post->media(10, ['video/mp4' => 'mp4'], 50_000_000)` gives the open files: up to ten photos in JPEG and the video. The video is left out if its type isn't in the list or if it's bigger than the limit in bytes
- `$key` is the same for each attempt to send one post. Pass it to the channel if the channel can tell repeated requests by a key
- If the channel didn't take the post, throw `PostFailed` with the reason for the owner. With `again: true` the site tries again in 1, 2, 4 and 8 minutes. Don't set `again` if the post may have come out already, for example when the connection broke: otherwise the channel may get two posts

If the channel belongs to a messenger that already has a bot module, extend `AdzerCMS\Posts\BotPostChannel`, as `packages/telegram-channel` does. The bot has to implement `AdzerCMS\Contracts\Notice\BotPosts`: `channel()` recognizes the address of a channel, `post()` sends a post. If the messenger refuses, `post()` throws `BotFailed`: with `again: true` the site tries again, with `silent: true` the owner is asked to check the channel first, because the messenger didn't answer and the post may be there already.
