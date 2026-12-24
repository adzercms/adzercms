<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramChannel\Tests;

use AdzerCMS\Contracts\Notice\BotGateway;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Posts\PostChannel;
use AdzerCMS\Posts\PostFailed;
use AdzerCMS\TelegramBot\TelegramBotGateway;
use AdzerCMS\TelegramChannel\TelegramChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TelegramChannelTest extends SchemaTestCase
{
    use Browser;
    use Configuration;

    private const BOT = 'bot.telegrambot.';
    private const ADDRESS = 'post.telegramchannel.'.TelegramChannel::ADDRESS;
    private const PAGE = 'https://site.example.org/1';
    private const CLIP = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2";

    /** @var list<array{string, string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([
            self::BOT.Switches::ENABLED => '1',
            self::BOT.BotGateway::TOKEN => 'bot-token',
            'post.telegramchannel.'.Switches::ENABLED => '1',
            self::ADDRESS => 'https://t.me/fences',
        ]);
    }

    /**
     * @param list<string> $photos
     * @param list<string> $parts
     */
    #[TestWith([[], null, 'sendMessage', ['"chat_id":"@fences"', '"link_preview_options":{"url":"https:\/\/site.example.org\/1"']], 'without files the page is shown by its preview')]
    #[TestWith([['a.png'], null, 'sendPhoto', ['name="chat_id"', '@fences', 'name="photo"; filename="a.png"', 'name="caption"', self::PAGE]], 'one photo')]
    #[TestWith([[], 'clip.mp4', 'sendVideo', ['name="video"; filename="video.mp4"', 'Content-Type: video/mp4', 'name="supports_streaming"']], 'one video')]
    #[TestWith([['a.png', 'b.png'], 'clip.mp4', 'sendMediaGroup', ['attach:\/\/file2', '"caption":"Fence', 'name="file0"; filename="a.png"', 'name="file2"; filename="video.mp4"']], 'an album')]
    #[TestWith([['a.png'], 'clip.txt', 'sendPhoto', ['name="photo"']], 'a file that is not a video of Telegram stays on the page')]
    #[Group('ACMS-POST-0010')]
    #[Group('ACMS-POST-0011')]
    #[Group('ACMS-US-0097')]
    public function testPostGoesOutWithItsFiles(array $photos, ?string $video, string $method, array $parts): void
    {
        $message = ['message_id' => 7, 'chat' => ['id' => -1001234567890, 'username' => 'fences']];
        $this->answer(new JsonMockResponse(['ok' => true, 'result' => 'sendMediaGroup' === $method ? [$message, ['message_id' => 8]] : $message]));

        $address = $this->publish(new Post(
            'Fence',
            'Oak',
            self::PAGE,
            array_map(fn (string $name): string => $this->picture($name)->getPathname(), $photos),
            null === $video ? null : $this->scratchFile($video, 'clip.mp4' === $video ? self::CLIP : 'text')->getPathname(),
        ));

        self::assertSame('https://t.me/fences/7', $address);
        self::assertSame(\sprintf(TelegramBotGateway::API, 'bot-token', $method), $this->sent[0][0]);
        foreach ($parts as $part) {
            self::assertStringContainsString($part, $this->sent[0][1]);
        }
    }

    #[Group('ACMS-POST-0010')]
    public function testPrivateChannelIsNamedByTheLinkOfItsPost(): void
    {
        $this->configure([self::ADDRESS => 'https://t.me/c/1234567890/15']);
        $this->answer(new JsonMockResponse(['ok' => true, 'result' => ['message_id' => 16, 'chat' => ['id' => -1001234567890]]]));

        self::assertSame('https://t.me/c/1234567890/16', $this->publish(new Post('Fence')));
        self::assertStringContainsString('"chat_id":"-1001234567890"', $this->sent[0][1]);
    }

    #[TestWith(['@fences', true])]
    #[TestWith(['t.me/fences/12', true])]
    #[TestWith(['https://t.me/+AbCdEf123456', false])]
    #[TestWith(['https://site.example.org/fences', false])]
    #[TestWith(['my fences', false])]
    #[Group('ACMS-POST-0010')]
    #[Group('ACMS-US-0097')]
    public function testOnlyAnAddressOfAChannelIsSaved(string $address, bool $saved): void
    {
        $refusal = self::service(Settings::class)->save(self::service(Catalog::class)->fields()[self::ADDRESS], $address);

        self::assertSame($saved ? null : self::phrase('posts.bot.address_invalid', ['channel' => 'Telegram']), $refusal?->reason->trans(self::service(TranslatorInterface::class)));
    }

    /** @return iterable<string, array{MockResponse|\Throwable, bool, string, string}> */
    public static function refusals(): iterable
    {
        yield 'the bot is not in the channel' => [new JsonMockResponse(['ok' => false, 'description' => 'Forbidden: bot is not a member'], ['http_code' => 403]), false, 'posts.bot.refused', 'the Telegram bot refused to send: Forbidden: bot is not a member'];
        yield 'the limit of the pace' => [new JsonMockResponse(['ok' => false, 'description' => 'Too Many Requests'], ['http_code' => 429]), true, 'posts.bot.busy', 'the Telegram bot refused to send: Too Many Requests'];
        yield 'the post may be out already, the token stays secret' => [new TransportException('Idle timeout reached for "https://api.telegram.org/botbot-token/sendMessage"'), false, 'posts.interrupted', 'the Telegram bot did not answer: Idle timeout reached for "https://api.telegram.org/bot***/sendMessage"'];
    }

    #[DataProvider('refusals')]
    #[Group('ACMS-POST-0007')]
    public function testRefusalOfTheChannelIsRepeatedOnlyWhenThePostIsNotOut(MockResponse|\Throwable $answer, bool $again, string $phrase, string $reason): void
    {
        $this->answer($answer);

        $failure = $this->refusal();

        self::assertSame([$again, $reason], [$failure->again, $failure->getPrevious()?->getMessage()]);
        self::assertSame(self::phrase($phrase, ['reason' => $reason]), $failure->reason->trans(self::service(TranslatorInterface::class)));
    }

    #[Group('ACMS-POST-0010')]
    public function testChannelWithoutItsBotNamesTheReason(): void
    {
        $this->configure([self::BOT.Switches::ENABLED => '']);

        self::assertSame(self::phrase('posts.bot.off'), $this->refusal()->reason->trans(self::service(TranslatorInterface::class)));
    }

    private function answer(MockResponse|\Throwable $answer): void
    {
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $this->sent[] = [$url, HttpAnswers::sent($options)];

            return $answer instanceof \Throwable ? throw $answer : $answer;
        });
    }

    private function refusal(): PostFailed
    {
        try {
            $this->publish(new Post('Fence'));
        } catch (PostFailed $failure) {
            return $failure;
        }
        self::fail('the channel took the post');
    }

    private function publish(Post $post): ?string
    {
        [$channel, $credentials] = self::service(Switches::class)->enabled(PostChannel::class)['telegramchannel'] ?? self::fail('the channel is not connected');

        return $channel->publish($credentials, $post, '1-1');
    }
}
