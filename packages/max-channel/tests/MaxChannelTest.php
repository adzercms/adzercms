<?php

declare(strict_types=1);

namespace AdzerCMS\MaxChannel\Tests;

use AdzerCMS\Contracts\Notice\BotGateway;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\MaxBot\MaxBotGateway;
use AdzerCMS\MaxChannel\MaxChannel;
use AdzerCMS\Posts\PostChannel;
use AdzerCMS\Posts\PostFailed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MaxChannelTest extends SchemaTestCase
{
    use Browser;
    use Configuration;

    private const BOT = 'bot.maxbot.';
    private const ADDRESS = 'post.maxchannel.'.MaxChannel::ADDRESS;
    private const STORE = 'https://store.example.org/';
    private const POSTING = 'POST '.MaxBotGateway::API.'/messages?chat_id=-72315495875479';
    private const CLIP = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2";

    /** @var list<string> */
    private array $calls = [];

    /** @var list<string> */
    private array $bodies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([
            self::BOT.Switches::ENABLED => '1',
            self::BOT.BotGateway::TOKEN => 'bot-token',
            'post.maxchannel.'.Switches::ENABLED => '1',
            self::ADDRESS => 'https://web.max.ru/-72315495875479',
        ]);
    }

    #[Group('ACMS-POST-0009')]
    #[Group('ACMS-POST-0012')]
    #[Group('ACMS-US-0097')]
    public function testPostGoesOutWithItsFilesAsSoonAsMaxHasTakenThem(): void
    {
        $clock = self::mockTime('2026-12-24 12:00:00');
        $this->answer([
            new JsonMockResponse(['url' => self::STORE.'photo']),
            new JsonMockResponse(['photos' => ['p1' => ['token' => 'photo-token']]]),
            new JsonMockResponse(['url' => self::STORE.'video', 'token' => 'video-token']),
            new MockResponse('<retval>1</retval>'),
            new JsonMockResponse(['code' => 'attachment.not.ready', 'message' => 'Key: errors.process.attachment'], ['http_code' => 400]),
            new JsonMockResponse(['code' => 'attachment.not.ready', 'message' => 'Key: errors.process.attachment'], ['http_code' => 400]),
            new JsonMockResponse(['message' => ['body' => ['mid' => 'm1'], 'url' => 'https://max.ru/fences/m1']]),
        ]);

        $address = $this->publish(new Post('Fence', 'Oak', 'https://site.example.org/1', [$this->picture('a.png')->getPathname()], $this->scratchFile('clip', self::CLIP)->getPathname()));

        self::assertSame('https://max.ru/fences/m1', $address);
        self::assertSame([
            'POST '.MaxBotGateway::API.'/uploads?type=image',
            'POST '.self::STORE.'photo',
            'POST '.MaxBotGateway::API.'/uploads?type=video',
            'POST '.self::STORE.'video',
            self::POSTING,
            self::POSTING,
            self::POSTING,
        ], $this->calls);
        self::assertStringContainsString('name="data"; filename="a.png"', $this->bodies[1]);
        self::assertStringContainsString('name="data"; filename="video.mp4"', $this->bodies[3]);
        self::assertSame(['text' => "Fence\n\nOak\n\nhttps://site.example.org/1", 'attachments' => [
            ['type' => 'image', 'payload' => ['photos' => ['p1' => ['token' => 'photo-token']]]],
            ['type' => 'video', 'payload' => ['token' => 'video-token']],
        ]], json_decode($this->bodies[6], true));
        self::assertSame('12:00:03', $clock->now()->format('H:i:s'), 'the pauses grow while the video is processed');
    }

    #[TestWith(['-72315495875479', true])]
    #[TestWith(['web.max.ru/-72315495875479?post=1', true])]
    #[TestWith(['https://web.max.ru/72315495', false], 'a dialog')]
    #[TestWith(['https://max.ru/fences', false], 'the public link carries no number')]
    #[Group('ACMS-POST-0012')]
    #[Group('ACMS-US-0097')]
    public function testOnlyAnAddressOfAChannelIsSaved(string $address, bool $saved): void
    {
        $refusal = self::service(Settings::class)->save(self::service(Catalog::class)->fields()[self::ADDRESS], $address);

        self::assertSame($saved ? null : self::phrase('posts.bot.address_invalid', ['channel' => 'MAX']), $refusal?->reason->trans(self::service(TranslatorInterface::class)));
    }

    /** @return iterable<string, array{list<MockResponse|\Throwable>, bool, string}> */
    public static function refusals(): iterable
    {
        yield 'the bot is not an administrator' => [[new JsonMockResponse(['code' => 'chat.denied', 'message' => 'chat denied'], ['http_code' => 403])], false, 'the MAX bot refused: chat denied'];
        yield 'a refusal under a good status' => [[new JsonMockResponse(['success' => false, 'code' => 'not.found', 'message' => 'chat not found'])], false, 'the MAX bot refused: chat not found'];
        yield 'the server fails' => [[new JsonMockResponse(['message' => 'try later'], ['http_code' => 503])], true, 'the MAX bot refused: try later'];
        yield 'the post may be out already' => [[new TransportException('no answer')], false, 'the MAX bot did not answer: no answer'];
    }

    /** @param list<MockResponse|\Throwable> $answers */
    #[DataProvider('refusals')]
    #[Group('ACMS-POST-0007')]
    public function testRefusalOfTheChannelIsRepeatedOnlyWhenThePostIsNotOut(array $answers, bool $again, string $reason): void
    {
        $this->answer($answers);

        self::assertSame([$again, $reason], $this->refusal(new Post('Fence')));
    }

    #[Group('ACMS-POST-0007')]
    public function testFileThatDidNotReachMaxIsSentAgain(): void
    {
        $post = new Post('Fence', photos: [$this->picture('a.png')->getPathname()]);
        $this->answer([new JsonMockResponse(['url' => self::STORE.'photo']), new TransportException('no answer')]);
        self::assertSame([true, 'MAX did not take the file: no answer'], $this->refusal($post));

        $this->answer([new JsonMockResponse(['url' => 'http://127.0.0.1/photo'])]);
        self::assertSame([false, 'MAX gave no address for the file'], $this->refusal($post), 'the file goes to a store with a domain only');
    }

    /** @param list<MockResponse|\Throwable> $answers */
    private function answer(array $answers): void
    {
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options) use (&$answers): MockResponse {
            $this->calls[] = $method.' '.$url;
            $this->bodies[] = HttpAnswers::sent($options);
            $answer = array_shift($answers) ?? self::fail(\sprintf('no answer for %s', $url));

            return $answer instanceof \Throwable ? throw $answer : $answer;
        });
    }

    /** @return array{bool, string|null} */
    private function refusal(Post $post): array
    {
        try {
            $this->publish($post);
        } catch (PostFailed $failure) {
            return [$failure->again, $failure->getPrevious()?->getMessage()];
        }
        self::fail('the channel took the post');
    }

    private function publish(Post $post): ?string
    {
        [$channel, $credentials] = self::service(Switches::class)->enabled(PostChannel::class)['maxchannel'] ?? self::fail('the channel is not connected');

        return $channel->publish($credentials, $post, '1-1');
    }
}
